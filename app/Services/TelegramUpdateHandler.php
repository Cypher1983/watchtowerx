<?php

declare(strict_types=1);

namespace App\Services;

use App\Services\SystemServices\TelegramConfigService;

/**
 * Acts on one update Telegram sent a channel's bot: a pressed alert button,
 * a chat command (TelegramCommandHandler), or /start in a private chat (with
 * a token from a profile it links that Telegram account, without one it
 * points to the profile). Everything else is ignored.
 */
class TelegramUpdateHandler
{
    private const PRIVATE_CHAT = 'private';

    private const START_COMMAND = '/start';

    public function __construct(
        private readonly TelegramService $telegram,
        private readonly TelegramLinkService $links,
        private readonly TelegramCallbackHandler $callbacks,
        private readonly TelegramCommandHandler $commands,
    ) {}

    /**
     * @param  array<string, mixed>  $update
     */
    public function handle(string $configName, array $update): void
    {
        if (is_array($update['callback_query'] ?? null)) {
            $this->callbacks->handle($configName, $update['callback_query']);

            return;
        }

        $message = $update['message'] ?? null;
        $chatId = is_array($message) ? ($message['chat']['id'] ?? null) : null;
        $text = is_array($message) ? ($message['text'] ?? null) : null;

        if (! is_int($chatId) || ! is_string($text)) {
            return;
        }

        $botToken = TelegramConfigService::getToken($configName);

        if (empty($botToken)) {
            return;
        }

        $payload = $this->startPayload($text);

        if ($payload !== null) {
            // Linking happens in a private chat only: a token posted in a group is
            // seen by everyone there.
            if (($message['chat']['type'] ?? null) === self::PRIVATE_CHAT) {
                $reply = $payload === '' ? $this->welcome() : $this->link($payload, $message['from'] ?? null);
                $this->telegram->sendMessage($botToken, (string) $chatId, $reply, 'MarkdownV2', true, $configName);
            }

            return;
        }

        $reply = $this->commands->reply($configName, $message);

        if ($reply !== null) {
            $messageId = $message['message_id'] ?? null;
            $this->telegram->sendMessage($botToken, (string) $chatId, $reply, 'MarkdownV2', true, $configName, null, is_int($messageId) ? $messageId : null);
        }
    }

    /**
     * What follows /start ("" for none), or null when the text is not /start.
     * Accepts "/start", "/start payload" and "/start@SomeBot payload".
     */
    private function startPayload(string $text): ?string
    {
        $parts = preg_split('/\s+/', trim($text), 2) ?: [];
        $command = $parts[0] ?? '';

        if ($command !== self::START_COMMAND && ! str_starts_with($command, self::START_COMMAND.'@')) {
            return null;
        }

        return trim($parts[1] ?? '');
    }

    /**
     * @param  mixed  $from  the message's sender, as Telegram sent it
     */
    private function link(string $token, mixed $from): string
    {
        $telegramUserId = is_array($from) ? ($from['id'] ?? null) : null;
        $username = is_array($from) && is_string($from['username'] ?? null) ? $from['username'] : null;
        $user = is_int($telegramUserId) ? $this->links->complete($token, $telegramUserId, $username) : null;

        if ($user === null) {
            return $this->telegram->escapeMarkdownV2('That link has expired or was already used. Get a new one from your profile:')."\n"
                .$this->profileLink();
        }

        return '✅ '.$this->telegram->escapeMarkdownV2('This Telegram account is now linked to ')
            .'*'.$this->telegram->escapeMarkdownV2($user->name).'*'
            .$this->telegram->escapeMarkdownV2(' in WatchTowerX.');
    }

    private function welcome(): string
    {
        return $this->telegram->escapeMarkdownV2('👋 This bot sends WatchTowerX alerts.')."\n"
            .$this->telegram->escapeMarkdownV2('To link this chat to your account, open your profile in WatchTowerX:')."\n"
            .$this->profileLink();
    }

    private function profileLink(): string
    {
        $profile = str_replace(['\\', ')'], ['\\\\', '\\)'], route('profile.edit'));

        return '['.$this->telegram->escapeMarkdownV2('Open my profile').']('.$profile.')';
    }
}
