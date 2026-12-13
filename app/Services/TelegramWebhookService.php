<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\TelegramConfig;

/**
 * Connects a channel's bot to our webhook and checks that an update really
 * comes from Telegram. The secret is derived from the bot token and the app
 * key, so nothing new is stored and a new token or key changes it.
 */
class TelegramWebhookService
{
    /** What Telegram sends us: messages to the bot and button presses. */
    public const ALLOWED_UPDATES = ['message', 'callback_query'];

    private const SECRET_CONTEXT = 'telegram-webhook|';

    public function __construct(
        private readonly TelegramService $telegram,
    ) {}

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

    public function urlFor(TelegramConfig $config): string
    {
        return route('telegram.webhook', $config);
    }

    /**
     * Telegram only calls HTTPS URLs, so a plain-HTTP APP_URL is refused here
     * rather than by Telegram. A connected channel is stamped, so profile
     * linking knows which bot listens, and its bot lists our commands.
     *
     * @return array{success: bool, error?: string}
     */
    public function connect(TelegramConfig $config): array
    {
        $url = $this->urlFor($config);

        if (! str_starts_with($url, 'https://')) {
            return ['success' => false, 'error' => 'Telegram only calls HTTPS addresses: set APP_URL to the https:// address of this site.'];
        }

        $result = $this->telegram->setWebhook($config->bot_token, $url, $this->secretFor($config), self::ALLOWED_UPDATES);

        if ($result['success']) {
            $config->update(['webhook_connected_at' => now()]);
            // Only the menu: commands work without it, so a failure here is not one.
            $this->telegram->setMyCommands($config->bot_token, TelegramCommandHandler::COMMANDS);
        }

        return $result;
    }
}
