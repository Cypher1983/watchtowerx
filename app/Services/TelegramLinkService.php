<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\TelegramConfig;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Links a user to their Telegram account. The profile hands out a deep link
 * to the bot carrying a one-time token; when the user presses Start, the bot
 * gets "/start <token>" and the token says whose account it is. Tokens live
 * in the cache only and are used once.
 */
class TelegramLinkService
{
    private const TOKEN_TTL_MINUTES = 15;

    /** Telegram allows 64 characters of A-Z, a-z, 0-9, _ and - after ?start=. */
    private const TOKEN_LENGTH = 32;

    private const TOKEN_KEY = 'telegram-link:';

    private const BOT_NAME_KEY = 'telegram-bot-username:';

    private const BOT_NAME_TTL_HOURS = 24;

    public function __construct(
        private readonly TelegramService $telegram,
    ) {}

    /**
     * The bot that hears /start: the active channel whose webhook was
     * connected last.
     */
    public function linkBot(): ?TelegramConfig
    {
        return TelegramConfig::active()
            ->whereNotNull('webhook_connected_at')
            ->orderByDesc('webhook_connected_at')
            ->first();
    }

    /**
     * A t.me link that opens the bot with a fresh token for this user, or
     * null when no bot listens or Telegram can't name it.
     */
    public function startUrl(User $user): ?string
    {
        $bot = $this->linkBot();
        $username = $bot ? $this->botUsernameFor($bot) : null;

        if ($username === null) {
            return null;
        }

        $token = Str::random(self::TOKEN_LENGTH);
        Cache::put($this->tokenKey($token), $user->id, now()->addMinutes(self::TOKEN_TTL_MINUTES));

        return "https://t.me/{$username}?start={$token}";
    }

    /**
     * Use a token: link the Telegram account to the user it was made for,
     * taking it off any other user. Null when the token is unknown, used,
     * expired or its user is no longer active.
     */
    public function complete(string $token, int $telegramUserId, ?string $telegramUsername): ?User
    {
        $userId = Cache::pull($this->tokenKey($token));
        $user = is_int($userId) ? User::active()->find($userId) : null;

        if ($user === null) {
            return null;
        }

        DB::transaction(function () use ($user, $telegramUserId, $telegramUsername): void {
            User::where('telegram_user_id', $telegramUserId)
                ->whereKeyNot($user->id)
                ->update(['telegram_user_id' => null, 'telegram_username' => null, 'telegram_linked_at' => null]);

            $user->update([
                'telegram_user_id' => $telegramUserId,
                'telegram_username' => $telegramUsername,
                'telegram_linked_at' => now(),
            ]);
        });

        return $user;
    }

    /**
     * What the profile shows about the user's link.
     *
     * @return array{linked: bool, username: ?string, linked_at: ?string}
     */
    public function profileState(User $user): array
    {
        return [
            'linked' => $user->telegram_user_id !== null,
            'username' => $user->telegram_username,
            'linked_at' => $user->telegram_linked_at?->toIso8601String(),
        ];
    }

    public function unlink(User $user): void
    {
        $user->update(['telegram_user_id' => null, 'telegram_username' => null, 'telegram_linked_at' => null]);
    }

    /**
     * The bot's @username without the @, cached per token, so a new token
     * asks Telegram again.
     */
    public function botUsernameFor(TelegramConfig $bot): ?string
    {
        $key = self::BOT_NAME_KEY.hash('sha256', $bot->bot_token);
        $cached = Cache::get($key);

        if (is_string($cached)) {
            return $cached;
        }

        $username = $this->telegram->getBotUsername($bot->bot_token);

        if ($username !== null) {
            Cache::put($key, $username, now()->addHours(self::BOT_NAME_TTL_HOURS));
        }

        return $username;
    }

    private function tokenKey(string $token): string
    {
        return self::TOKEN_KEY.hash('sha256', $token);
    }
}
