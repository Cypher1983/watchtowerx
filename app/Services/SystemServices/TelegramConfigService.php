<?php

declare(strict_types=1);

namespace App\Services\SystemServices;

use App\Models\TelegramConfig;
use Illuminate\Support\Facades\Cache;

class TelegramConfigService
{
    private const CACHE_KEY = 'telegram_configs';
    private const CACHE_TTL = 3600;

    /**
     * Get all active configuration values
     */
    public static function all(): array
    {
        return Cache::remember(self::CACHE_KEY, self::CACHE_TTL, function () {
            return TelegramConfig::active()->get()->keyBy('name')->toArray();
        });
    }

    /**
     * Get a specific configuration by name
     */
    public static function get(string $name): ?array
    {
        $configs = self::all();
        return $configs[$name] ?? null;
    }

    /**
     * Get bot token for a specific config
     */
    public static function getToken(string $name): ?string
    {
        // Read from the (encrypted) row, never from the cache: cached arrays must
        // not hold the decrypted token.
        return TelegramConfig::getByName($name)?->bot_token;
    }

    /**
     * Get chat ID for a specific config
     */
    public static function getChatId(string $name): ?string
    {
        $config = self::get($name);
        return $config ? $config['chat_id'] : null;
    }

    /**
     * Create a new telegram config
     */
    public static function create(array $data): TelegramConfig
    {
        $config = TelegramConfig::create($data);
        self::clearCache();
        return $config;
    }

    /**
     * Update an existing telegram config
     */
    public static function update(string $name, array $data): bool
    {
        $config = TelegramConfig::where('name', $name)->first();
        if (!$config) return false;

        $config->update($data);
        self::clearCache();
        return true;
    }

    /**
     * Delete a telegram config
     */
    public static function delete(string $name): bool
    {
        $deleted = TelegramConfig::where('name', $name)->delete();
        if ($deleted) self::clearCache();
        return $deleted > 0;
    }

    /**
     * Clear the configuration cache
     */
    public static function clearCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * Get all configs for frontend (without sensitive data)
     */
    public static function getForFrontend(): array
    {
        return TelegramConfig::all()->map(function ($config) {
            return [
                'id' => $config->id,
                'name' => $config->name,
                'chat_id' => $config->chat_id,
                'description' => $config->description,
                'is_active' => $config->is_active,
                'webhook_connected_at' => $config->webhook_connected_at?->toIso8601String(),
                'bot_token_masked' => $config->bot_token ? '••••••••••••••••' : null,
            ];
        })->toArray();
    }
}
