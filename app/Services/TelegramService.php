<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use App\Models\TelegramActivity;

class TelegramService
{
    /** A slow Telegram API must not hold a queue worker until the job times out. */
    private const TIMEOUT_SECONDS = 10;

    /** Screenshots are uploads, so they get longer. */
    private const PHOTO_TIMEOUT_SECONDS = 30;

    /** Retries after the first try, for connection errors, 5xx and rate limits. */
    private const RETRIES = 2;

    /** Wait before retry n is n times this. */
    private const BACKOFF_MILLISECONDS = 1000;

    /** A rate limit asking for a longer wait is not worth holding the worker for. */
    private const MAX_RETRY_AFTER_SECONDS = 30;

    private const HTTP_TOO_MANY_REQUESTS = 429;

    private const HTTP_SERVER_ERROR = 500;

    /**
     * Send a message to Telegram
     *
     * @param string $botToken
     * @param string $chatId
     * @param string $message
     * @param string $parseMode
     * @return array
     */
    public function sendMessage(string $botToken, string $chatId, string $message, string $parseMode = 'MarkdownV2', bool $disableLinkPreview = false): array
    {
        // Nothing is sent, so nothing goes in the activity log either.
        if (\App\Services\SystemServices\ConfigService::get('telegram_disabled', false)) {
            Log::info("Telegram messages are disabled in configuration.");
            return [
                'success' => false,
                'disabled' => true,
                'message' => 'Telegram messaging is disabled'
            ];
        } else {
            try {
                $payload = [
                    'chat_id' => $chatId,
                    'text' => $message,
                    'parse_mode' => $parseMode,
                ];
                if ($disableLinkPreview) {
                    $payload['link_preview_options'] = ['is_disabled' => true];
                }
                $response = $this->telegram(self::TIMEOUT_SECONDS)
                    ->post("https://api.telegram.org/bot{$botToken}/sendMessage", $payload);

                if ($response->successful()) {
                    Log::info("Message sent to Telegram successfully");

                    // Log activity to database
                    $this->logActivity($message);

                    return [
                        'success' => true,
                        'response' => $response->json(),
                        'message' => 'Message sent successfully'
                    ];
                } else {
                    Log::error("Telegram API error: " . $response->body());

                    return [
                        'success' => false,
                        'error' => $response->body(),
                        'message' => 'Failed to send message'
                    ];
                }
            } catch (\Exception $e) {
                // HTTP client errors quote the request URL, which embeds the bot token.
                $error = $this->redactToken($e->getMessage(), $botToken);
                Log::error("Exception sending Telegram message: " . $error);

                return [
                    'success' => false,
                    'error' => $error,
                    'message' => 'Exception occurred while sending message'
                ];
            }
        }
    }

    /**
     * Send a message using a specific configuration
     *
     * @param string|null $configName null when no channel is configured (e.g. AlertChannelResolver found none)
     * @param string $message
     * @param string $parseMode
     * @return array
     */
    public function sendMessageByConfig(?string $configName, string $message, string $parseMode = 'MarkdownV2', bool $disableLinkPreview = false): array
    {
        if ($configName === null) {
            Log::warning('Telegram message not sent: no channel configured');

            return [
                'success' => false,
                'error' => 'No Telegram channel configured',
                'message' => 'No Telegram channel configured',
            ];
        }

        $botToken = \App\Services\SystemServices\TelegramConfigService::getToken($configName);
        $chatId = \App\Services\SystemServices\TelegramConfigService::getChatId($configName);

        if (empty($botToken) || empty($chatId)) {
            Log::error("Telegram configuration missing for '{$configName}': bot_token or chat_id not set");
            return [
                'success' => false,
                'error' => 'Telegram configuration missing',
                'message' => "Bot token or chat ID not configured for '{$configName}'"
            ];
        }

        return $this->sendMessage($botToken, $chatId, $message, $parseMode, $disableLinkPreview);
    }

    public function sendPhotoFile(string $botToken, string $chatId, string $filePath): array
    {
        // Same kill-switch as text messages: disabling Telegram must silence screenshots too.
        if (\App\Services\SystemServices\ConfigService::get('telegram_disabled', false)) {
            Log::info('Telegram messages are disabled in configuration; photo not sent.');

            return ['success' => false, 'disabled' => true, 'message' => 'Telegram messaging is disabled'];
        }

        try {
            $response = $this->telegram(self::PHOTO_TIMEOUT_SECONDS)
                ->attach('photo', file_get_contents($filePath), 'screenshot.png')
                ->post("https://api.telegram.org/bot{$botToken}/sendPhoto", [
                    'chat_id' => $chatId,
                ]);

            if ($response->successful()) {
                return ['success' => true, 'response' => $response->json()];
            }

            return ['success' => false, 'error' => $response->body()];
        } catch (\Exception $e) {
            return ['success' => false, 'error' => $this->redactToken($e->getMessage(), $botToken)];
        }
    }

    /**
     * An HTTP client for the Telegram API that times out and retries what a
     * retry can fix. Other 4xx (bad MarkdownV2, a wrong chat) fail at once;
     * the last failed response is returned rather than thrown.
     */
    private function telegram(int $timeoutSeconds): PendingRequest
    {
        return Http::timeout($timeoutSeconds)->retry(
            self::RETRIES + 1,
            fn (int $attempt, \Throwable $e): int => $this->retryDelayMilliseconds($attempt, $e),
            fn (\Throwable $e): bool => $this->shouldRetry($e),
            throw: false,
        );
    }

    private function shouldRetry(\Throwable $e): bool
    {
        if ($e instanceof ConnectionException) {
            return true;
        }

        if (! $e instanceof RequestException) {
            return false;
        }

        if ($e->response->status() === self::HTTP_TOO_MANY_REQUESTS) {
            return $this->retryAfterSeconds($e) <= self::MAX_RETRY_AFTER_SECONDS;
        }

        return $e->response->status() >= self::HTTP_SERVER_ERROR;
    }

    private function retryDelayMilliseconds(int $attempt, \Throwable $e): int
    {
        if ($e instanceof RequestException && $e->response->status() === self::HTTP_TOO_MANY_REQUESTS) {
            return $this->retryAfterSeconds($e) * 1000;
        }

        return self::BACKOFF_MILLISECONDS * $attempt;
    }

    /** The wait Telegram asks for with a 429 (parameters.retry_after); 1 s if it gives none. */
    private function retryAfterSeconds(RequestException $e): int
    {
        $retryAfter = $e->response->json('parameters.retry_after');

        return is_int($retryAfter) && $retryAfter > 0 ? $retryAfter : 1;
    }

    /**
     * Removes the bot token from text that may be logged or shown (errors quote
     * the request URL https://api.telegram.org/bot<token>/...).
     */
    private function redactToken(string $text, string $botToken): string
    {
        return $botToken === '' ? $text : str_replace($botToken, '[bot-token]', $text);
    }

    public function sendPhotoByConfig(?string $configName, string $filePath): array
    {
        if ($configName === null) {
            return ['success' => false, 'error' => 'No Telegram channel configured'];
        }

        $botToken = \App\Services\SystemServices\TelegramConfigService::getToken($configName);
        $chatId   = \App\Services\SystemServices\TelegramConfigService::getChatId($configName);

        if (empty($botToken) || empty($chatId)) {
            return ['success' => false, 'error' => 'Telegram configuration missing'];
        }

        return $this->sendPhotoFile($botToken, $chatId, $filePath);
    }

    /**
     * Escape text for MarkdownV2 format
     *
     * @param string|null $text
     * @return string
     */
    public function escapeMarkdownV2(?string $text): string
    {
        if ($text === null) {
            return 'N/A';
        }

        return preg_replace('/([_*\[\]()~`>#+\-=|{}\.!])/', '\\\\$1', $text);
    }

    /**
     * Log Telegram activity to database
     *
     * @param string $message
     * @return void
     */
    protected function logActivity(string $message): void
    {
        try {
            TelegramActivity::create([
                'message_text' => $message,
                'sent_at' => now(),
            ]);
        } catch (\Exception $e) {
            Log::error("Failed to log Telegram activity: " . $e->getMessage());
        }
    }

    /**
     * Get recent Telegram activity
     *
     * @param int $limit
     * @return \Illuminate\Database\Eloquent\Collection
     */
    public function getRecentActivity(int $limit = 50): \Illuminate\Database\Eloquent\Collection
    {
        return TelegramActivity::orderBy('sent_at', 'desc')
            ->limit($limit)
            ->get();
    }
}
