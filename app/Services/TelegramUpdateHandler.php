<?php

declare(strict_types=1);

namespace App\Services;

use App\Services\SystemServices\TelegramConfigService;

/**
 * Acts on one update Telegram sent a channel's bot. For now the bot only
 * answers /start in a private chat; everything else is ignored.
 */
class TelegramUpdateHandler
{
    private const PRIVATE_CHAT = 'private';

    private const START_COMMAND = '/start';

    public function __construct(
        private readonly TelegramService $telegram,
    ) {}

    /**
     * @param  array<string, mixed>  $update
     */
    public function handle(string $configName, array $update): void
    {
        $message = $update['message'] ?? null;

        if (! is_array($message) || ($message['chat']['type'] ?? null) !== self::PRIVATE_CHAT) {
            return;
        }

        $chatId = $message['chat']['id'] ?? null;
        $text = $message['text'] ?? null;

        if (! is_int($chatId) || ! is_string($text) || ! $this->isStart($text)) {
            return;
        }

        $botToken = TelegramConfigService::getToken($configName);

        if (empty($botToken)) {
            return;
        }

        $this->telegram->sendMessage($botToken, (string) $chatId, $this->welcome(), 'MarkdownV2', true, $configName);
    }

    /** "/start", "/start payload" or "/start@SomeBot". */
    private function isStart(string $text): bool
    {
        $command = strtok(trim($text), " \n") ?: '';

        return $command === self::START_COMMAND || str_starts_with($command, self::START_COMMAND.'@');
    }

    private function welcome(): string
    {
        $profile = str_replace(['\\', ')'], ['\\\\', '\\)'], route('profile.edit'));

        return $this->telegram->escapeMarkdownV2('👋 This bot sends WatchTowerX alerts.')."\n"
            .$this->telegram->escapeMarkdownV2('To link this chat to your account, open your profile in WatchTowerX:')."\n"
            .'['.$this->telegram->escapeMarkdownV2('Open my profile').']('.$profile.')';
    }
}
