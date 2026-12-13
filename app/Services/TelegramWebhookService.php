<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\TelegramConfig;

/**
 * Checks that an update really comes from Telegram. The secret is derived
 * from the bot token and the app key, so nothing new is stored and a new
 * token or key changes it.
 */
class TelegramWebhookService
{
    private const SECRET_CONTEXT = 'telegram-webhook|';

    /**
     * 43 characters of A-Z, a-z, 0-9, _ and -, as Telegram requires.
     */
    public function secretFor(TelegramConfig $config): string
    {
        $mac = hash_hmac('sha256', self::SECRET_CONTEXT.$config->bot_token, (string) config('app.key'), true);

        return rtrim(strtr(base64_encode($mac), '+/', '-_'), '=');
    }

    public function isValidSecret(TelegramConfig $config, ?string $secret): bool
    {
        return is_string($secret) && hash_equals($this->secretFor($config), $secret);
    }
}
