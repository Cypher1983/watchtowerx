<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use App\Models\TelegramActivity;

class TelegramService
{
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
        if (\App\Services\SystemServices\ConfigService::get('telegram_disabled', false)) {
            $this->logActivity($message);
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
                $response = Http::post("https://api.telegram.org/bot{$botToken}/sendMessage", $payload);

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
     * Send a message using default configuration
     *
     * @param string $message
     * @param string $parseMode
     * @return array
     */
    public function sendDefaultMessage(string $message, string $parseMode = 'MarkdownV2'): array
    {
        return $this->sendMessageByConfig('support', $message, $parseMode);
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
            $response = Http::attach('photo', file_get_contents($filePath), 'screenshot.png')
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
     * Removes the bot token from text that may be logged or shown (errors quote
     * the request URL https://api.telegram.org/bot<token>/...).
     */
    private function redactToken(string $text, string $botToken): string
    {
        return $botToken === '' ? $text : str_replace($botToken, '[bot-token]', $text);
    }

    public function sendDefaultPhoto(string $filePath): array
    {
        return $this->sendPhotoByConfig('support', $filePath);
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
