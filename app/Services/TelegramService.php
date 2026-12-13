<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\TelegramActivity;
use App\Services\SystemServices\ConfigService;
use App\Services\SystemServices\TelegramConfigService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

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

    /** The log's error for a send held while Telegram is paused. */
    private const PAUSED = 'Telegram is paused in Settings';

    /** The log's text for a screenshot, whose file is not kept. */
    private const PHOTO_LOG_TEXT = 'Screenshot';

    /** A rate limit asking for a longer wait is not worth holding the worker for. */
    private const MAX_RETRY_AFTER_SECONDS = 30;

    private const HTTP_TOO_MANY_REQUESTS = 429;

    private const HTTP_SERVER_ERROR = 500;

    /** Telegram cuts a button press's notice at 200 characters. */
    private const MAX_CALLBACK_ANSWER_LENGTH = 200;

    /** The longest photo caption Telegram takes. */
    public const MAX_CAPTION_LENGTH = 1024;

    /**
     * Send a message and log it: sent (with Telegram's message id), failed
     * (with the error) or held while Telegram is paused in Settings.
     *
     * @param  string|null  $channel  the Telegram config it went to, for the log and a later resend
     * @param  int|null  $resendOf  the log row this send repeats
     * @param  int|null  $replyTo  the Telegram message id this one answers
     * @param  array<string, mixed>|null  $replyMarkup  e.g. an inline_keyboard of buttons
     * @param  bool  $silent  delivered without a notification sound (quiet hours)
     * @return array<string, mixed>
     */
    public function sendMessage(string $botToken, string $chatId, string $message, string $parseMode = 'MarkdownV2', bool $disableLinkPreview = false, ?string $channel = null, ?int $resendOf = null, ?int $replyTo = null, ?array $replyMarkup = null, bool $silent = false): array
    {
        $log = [
            'message_text' => $message,
            'channel' => $channel,
            'kind' => TelegramActivity::KIND_MESSAGE,
            'parse_mode' => $parseMode,
            'disable_link_preview' => $disableLinkPreview,
            'resend_of_id' => $resendOf,
        ];

        // Nothing is sent: the log says it was held, not sent.
        if (ConfigService::get('telegram_disabled', false)) {
            Log::info('Telegram messages are disabled in configuration.');
            $activity = $this->logActivity($log + ['status' => TelegramActivity::STATUS_HELD, 'error' => self::PAUSED]);

            return [
                'success' => false,
                'disabled' => true,
                'message' => 'Telegram messaging is disabled',
                'activity_id' => $activity?->id,
            ];
        }

        try {
            $payload = [
                'chat_id' => $chatId,
                'text' => $message,
                'parse_mode' => $parseMode,
            ];
            if ($disableLinkPreview) {
                $payload['link_preview_options'] = ['is_disabled' => true];
            }
            if ($replyTo !== null) {
                $payload['reply_parameters'] = $this->replyParameters($replyTo);
            }
            if ($replyMarkup !== null) {
                $payload['reply_markup'] = $replyMarkup;
            }
            if ($silent) {
                $payload['disable_notification'] = true;
            }
            $response = $this->telegram(self::TIMEOUT_SECONDS)
                ->post("https://api.telegram.org/bot{$botToken}/sendMessage", $payload);

            if ($response->successful()) {
                Log::info('Message sent to Telegram successfully');
                $activity = $this->logActivity($log + [
                    'status' => TelegramActivity::STATUS_SENT,
                    'telegram_message_id' => $this->messageId($response->json('result.message_id')),
                ]);

                return [
                    'success' => true,
                    'response' => $response->json(),
                    'message' => 'Message sent successfully',
                    'activity_id' => $activity?->id,
                ];
            }

            Log::error('Telegram API error: '.$response->body());
            $activity = $this->logActivity($log + ['status' => TelegramActivity::STATUS_FAILED, 'error' => $response->body()]);

            return [
                'success' => false,
                'error' => $response->body(),
                'message' => 'Failed to send message',
                'activity_id' => $activity?->id,
            ];
        } catch (\Exception $e) {
            // HTTP client errors quote the request URL, which embeds the bot token.
            $error = $this->redactToken($e->getMessage(), $botToken);
            Log::error('Exception sending Telegram message: '.$error);
            $activity = $this->logActivity($log + ['status' => TelegramActivity::STATUS_FAILED, 'error' => $error]);

            return [
                'success' => false,
                'error' => $error,
                'message' => 'Exception occurred while sending message',
                'activity_id' => $activity?->id,
            ];
        }
    }

    /**
     * Send a message using a specific configuration
     *
     * @param  string|null  $configName  null when no channel is configured (e.g. AlertChannelResolver found none)
     * @param  array<string, mixed>|null  $replyMarkup  e.g. an inline_keyboard of buttons
     */
    public function sendMessageByConfig(?string $configName, string $message, string $parseMode = 'MarkdownV2', bool $disableLinkPreview = false, ?int $resendOf = null, ?int $replyTo = null, ?array $replyMarkup = null, bool $silent = false): array
    {
        $log = [
            'message_text' => $message,
            'channel' => $configName,
            'kind' => TelegramActivity::KIND_MESSAGE,
            'parse_mode' => $parseMode,
            'disable_link_preview' => $disableLinkPreview,
            'resend_of_id' => $resendOf,
            'status' => TelegramActivity::STATUS_FAILED,
        ];

        if ($configName === null) {
            Log::warning('Telegram message not sent: no channel configured');
            $this->logActivity($log + ['error' => 'No Telegram channel configured']);

            return [
                'success' => false,
                'error' => 'No Telegram channel configured',
                'message' => 'No Telegram channel configured',
            ];
        }

        $botToken = TelegramConfigService::getToken($configName);
        $chatId = TelegramConfigService::getChatId($configName);

        if (empty($botToken) || empty($chatId)) {
            Log::error("Telegram configuration missing for '{$configName}': bot_token or chat_id not set");
            $this->logActivity($log + ['error' => 'Bot token or chat ID not configured']);

            return [
                'success' => false,
                'error' => 'Telegram configuration missing',
                'message' => "Bot token or chat ID not configured for '{$configName}'",
            ];
        }

        return $this->sendMessage($botToken, $chatId, $message, $parseMode, $disableLinkPreview, $configName, $resendOf, $replyTo, $replyMarkup, $silent);
    }

    /**
     * Change the text of a message sent earlier, logged as an edit of that
     * message: sent, failed or held while Telegram is paused.
     *
     * @return array<string, mixed>
     */
    public function editMessageTextByConfig(string $configName, int $messageId, string $text, string $parseMode = 'MarkdownV2'): array
    {
        $log = [
            'message_text' => $text,
            'channel' => $configName,
            'kind' => TelegramActivity::KIND_EDIT,
            'parse_mode' => $parseMode,
            'telegram_message_id' => $messageId,
        ];

        if (ConfigService::get('telegram_disabled', false)) {
            $this->logActivity($log + ['status' => TelegramActivity::STATUS_HELD, 'error' => self::PAUSED]);

            return ['success' => false, 'disabled' => true, 'message' => 'Telegram messaging is disabled'];
        }

        $botToken = TelegramConfigService::getToken($configName);
        $chatId = TelegramConfigService::getChatId($configName);

        if (empty($botToken) || empty($chatId)) {
            $this->logActivity($log + ['status' => TelegramActivity::STATUS_FAILED, 'error' => 'Bot token or chat ID not configured']);

            return ['success' => false, 'error' => 'Telegram configuration missing'];
        }

        try {
            $response = $this->telegram(self::TIMEOUT_SECONDS)
                ->post("https://api.telegram.org/bot{$botToken}/editMessageText", [
                    'chat_id' => $chatId,
                    'message_id' => $messageId,
                    'text' => $text,
                    'parse_mode' => $parseMode,
                ]);

            if ($response->successful()) {
                $activity = $this->logActivity($log + ['status' => TelegramActivity::STATUS_SENT]);

                return ['success' => true, 'response' => $response->json(), 'activity_id' => $activity?->id];
            }

            $this->logActivity($log + ['status' => TelegramActivity::STATUS_FAILED, 'error' => $response->body()]);

            return ['success' => false, 'error' => $response->body()];
        } catch (\Exception $e) {
            $error = $this->redactToken($e->getMessage(), $botToken);
            $this->logActivity($log + ['status' => TelegramActivity::STATUS_FAILED, 'error' => $error]);

            return ['success' => false, 'error' => $error];
        }
    }

    /**
     * Point the bot's updates at a URL of ours. Telegram sends the secret back
     * in X-Telegram-Bot-Api-Secret-Token with every update.
     *
     * @param  list<string>  $allowedUpdates
     * @return array{success: bool, error?: string}
     */
    public function setWebhook(string $botToken, string $url, string $secret, array $allowedUpdates): array
    {
        try {
            $response = $this->telegram(self::TIMEOUT_SECONDS)
                ->post("https://api.telegram.org/bot{$botToken}/setWebhook", [
                    'url' => $url,
                    'secret_token' => $secret,
                    'allowed_updates' => $allowedUpdates,
                ]);

            if ($response->successful() && $response->json('ok') === true) {
                return ['success' => true];
            }

            return ['success' => false, 'error' => (string) ($response->json('description') ?? $response->body())];
        } catch (\Exception $e) {
            return ['success' => false, 'error' => $this->redactToken($e->getMessage(), $botToken)];
        }
    }

    /**
     * The commands Telegram lists in the bot's menu.
     *
     * @param  array<string, string>  $commands  command (without the /) => description
     */
    public function setMyCommands(string $botToken, array $commands): bool
    {
        $list = [];
        foreach ($commands as $command => $description) {
            $list[] = ['command' => $command, 'description' => $description];
        }

        try {
            return $this->telegram(self::TIMEOUT_SECONDS)
                ->post("https://api.telegram.org/bot{$botToken}/setMyCommands", ['commands' => $list])
                ->successful();
        } catch (\Exception $e) {
            Log::warning('Could not set the Telegram bot commands: '.$this->redactToken($e->getMessage(), $botToken));

            return false;
        }
    }

    /**
     * Ends the spinner on a pressed button, with a short notice (a pop-up the
     * user must close when $showAlert). Not logged: it is not a message.
     */
    public function answerCallbackQuery(string $botToken, string $callbackQueryId, string $text, bool $showAlert = false): bool
    {
        try {
            return $this->telegram(self::TIMEOUT_SECONDS)
                ->post("https://api.telegram.org/bot{$botToken}/answerCallbackQuery", [
                    'callback_query_id' => $callbackQueryId,
                    'text' => mb_substr($text, 0, self::MAX_CALLBACK_ANSWER_LENGTH),
                    'show_alert' => $showAlert,
                ])->successful();
        } catch (\Exception $e) {
            Log::warning('Could not answer a Telegram button press: '.$this->redactToken($e->getMessage(), $botToken));

            return false;
        }
    }

    /**
     * The bot's @username, without the @, or null when Telegram can't say.
     */
    public function getBotUsername(string $botToken): ?string
    {
        try {
            $response = $this->telegram(self::TIMEOUT_SECONDS)->get("https://api.telegram.org/bot{$botToken}/getMe");
            $username = $response->json('result.username');

            return $response->successful() && is_string($username) && $username !== '' ? $username : null;
        } catch (\Exception $e) {
            Log::warning('Could not ask Telegram for the bot name: '.$this->redactToken($e->getMessage(), $botToken));

            return null;
        }
    }

    /**
     * Send a screenshot and log it like a message (the file itself is not kept).
     *
     * @param  string|null  $caption  MarkdownV2 text under the photo, at most MAX_CAPTION_LENGTH
     * @param  int|null  $replyTo  the Telegram message id the photo answers
     * @return array<string, mixed>
     */
    public function sendPhotoFile(string $botToken, string $chatId, string $filePath, ?string $channel = null, ?string $caption = null, ?int $replyTo = null, bool $silent = false): array
    {
        $log = [
            'message_text' => $caption ?? self::PHOTO_LOG_TEXT,
            'channel' => $channel,
            'kind' => TelegramActivity::KIND_PHOTO,
            'parse_mode' => $caption === null ? null : 'MarkdownV2',
        ];

        // Same kill-switch as text messages: disabling Telegram must silence screenshots too.
        if (ConfigService::get('telegram_disabled', false)) {
            Log::info('Telegram messages are disabled in configuration; photo not sent.');
            $this->logActivity($log + ['status' => TelegramActivity::STATUS_HELD, 'error' => self::PAUSED]);

            return ['success' => false, 'disabled' => true, 'message' => 'Telegram messaging is disabled'];
        }

        try {
            $response = $this->telegram(self::PHOTO_TIMEOUT_SECONDS)
                ->attach('photo', file_get_contents($filePath), 'screenshot.png')
                ->post("https://api.telegram.org/bot{$botToken}/sendPhoto", $this->photoFields($chatId, $caption, $replyTo, $silent));

            if ($response->successful()) {
                $this->logActivity($log + [
                    'status' => TelegramActivity::STATUS_SENT,
                    'telegram_message_id' => $this->messageId($response->json('result.message_id')),
                ]);

                return ['success' => true, 'response' => $response->json()];
            }

            $this->logActivity($log + ['status' => TelegramActivity::STATUS_FAILED, 'error' => $response->body()]);

            return ['success' => false, 'error' => $response->body()];
        } catch (\Exception $e) {
            $error = $this->redactToken($e->getMessage(), $botToken);
            $this->logActivity($log + ['status' => TelegramActivity::STATUS_FAILED, 'error' => $error]);

            return ['success' => false, 'error' => $error];
        }
    }

    /**
     * The form fields of a sendPhoto upload; nested values go as JSON.
     *
     * @return array<string, string>
     */
    private function photoFields(string $chatId, ?string $caption, ?int $replyTo, bool $silent): array
    {
        $fields = ['chat_id' => $chatId];

        if ($caption !== null) {
            $fields['caption'] = $caption;
            $fields['parse_mode'] = 'MarkdownV2';
        }

        if ($replyTo !== null) {
            $fields['reply_parameters'] = (string) json_encode($this->replyParameters($replyTo));
        }

        if ($silent) {
            $fields['disable_notification'] = 'true';
        }

        return $fields;
    }

    /**
     * A reply that is still sent if the message it answers was deleted.
     *
     * @return array{message_id: int, allow_sending_without_reply: true}
     */
    private function replyParameters(int $messageId): array
    {
        return ['message_id' => $messageId, 'allow_sending_without_reply' => true];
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

    /**
     * @param  string|null  $caption  MarkdownV2 text under the photo, at most MAX_CAPTION_LENGTH
     * @param  int|null  $replyTo  the Telegram message id the photo answers
     * @return array<string, mixed>
     */
    public function sendPhotoByConfig(?string $configName, string $filePath, ?string $caption = null, ?int $replyTo = null, bool $silent = false): array
    {
        if ($configName === null) {
            return ['success' => false, 'error' => 'No Telegram channel configured'];
        }

        $botToken = TelegramConfigService::getToken($configName);
        $chatId = TelegramConfigService::getChatId($configName);

        if (empty($botToken) || empty($chatId)) {
            return ['success' => false, 'error' => 'Telegram configuration missing'];
        }

        return $this->sendPhotoFile($botToken, $chatId, $filePath, $configName, $caption, $replyTo, $silent);
    }

    /**
     * Escape text for MarkdownV2 format
     */
    public function escapeMarkdownV2(?string $text): string
    {
        if ($text === null) {
            return 'N/A';
        }

        return preg_replace('/([_*\[\]()~`>#+\-=|{}\.!])/', '\\\\$1', $text);
    }

    /**
     * Log a send. A failure to log never fails the send itself.
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function logActivity(array $attributes): ?TelegramActivity
    {
        if (isset($attributes['error'])) {
            $attributes['error'] = mb_substr((string) $attributes['error'], 0, TelegramActivity::MAX_ERROR_LENGTH);
        }

        try {
            return TelegramActivity::create($attributes + ['sent_at' => now()]);
        } catch (\Exception $e) {
            Log::error('Failed to log Telegram activity: '.$e->getMessage());

            return null;
        }
    }

    private function messageId(mixed $value): ?int
    {
        return is_int($value) ? $value : null;
    }

    /**
     * Get recent Telegram activity
     */
    public function getRecentActivity(int $limit = 50): Collection
    {
        return TelegramActivity::orderBy('sent_at', 'desc')
            ->limit($limit)
            ->get();
    }
}
