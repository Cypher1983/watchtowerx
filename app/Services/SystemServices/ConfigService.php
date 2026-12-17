<?php

declare(strict_types=1);

namespace App\Services\SystemServices;

use App\Models\Config;
use Illuminate\Support\Facades\Cache;

class ConfigService
{
    /**
     * Cache key for config data
     */
    private const CACHE_KEY = 'app_config';

    private const CACHE_TTL = 3600; // 1 hour

    /** The clock the Ops Board TV shows when quiet, unless Settings names another page. */
    public const DEFAULT_OPS_BOARD_IDLE_URL = 'https://clockie.app/';

    /**
     * Get all configuration values
     */
    public static function all(): array
    {
        return Cache::remember(self::CACHE_KEY, self::CACHE_TTL, function () {
            $config = Config::getInstance();

            return [
                'send_monitored_site_email' => $config->send_monitored_site_email,
                'send_monitored_site_notifications' => $config->send_monitored_site_notifications,
                'telegram_disabled' => $config->telegram_disabled,
                'url_monitor_timeout_seconds' => $config->url_monitor_timeout_seconds,
                'beacon_silence_threshold_minutes' => $config->beacon_silence_threshold_minutes,
                'resource_alert_thresholds' => $config->resource_alert_thresholds ?? [50, 75, 90],
                'monitoring_telegram_config_id' => $config->monitoring_telegram_config_id,
                'resolv_integration' => $config->resolv_integration,
                'resolv_base_url' => $config->resolv_base_url,
                // This array is cached and shared with every page, so it says
                // only whether a key is saved, never the key itself.
                'resolv_api_key_set' => filled($config->resolv_api_key),
                'github_integration' => $config->github_integration,
                'github_organisation' => $config->github_organisation,
                'github_app_id' => $config->github_app_id,
                'github_installation_id' => $config->github_installation_id,
                // As with Resolv: whether a key is saved and when, never the key.
                'github_private_key_set' => filled($config->github_private_key),
                'github_private_key_uploaded_at' => $config->github_private_key_uploaded_at?->toIso8601String(),
                'github_permissions' => $config->github_permissions,
                'ops_board_sounds' => $config->ops_board_sounds,
                'ops_board_idle_minutes' => $config->ops_board_idle_minutes,
                'ops_board_idle_url' => $config->ops_board_idle_url ?? self::DEFAULT_OPS_BOARD_IDLE_URL,
                'security_alerts' => $config->security_alerts,
                'isp_email_sending' => $config->isp_email_sending,
            ];
        });
    }

    /**
     * The Resolv integration key, read uncached so it never lands in the cache store.
     */
    public static function resolvApiKey(): ?string
    {
        $key = Config::getInstance()->resolv_api_key;

        return filled($key) ? $key : null;
    }

    /**
     * The GitHub App's private key (PEM), read uncached so it never lands in the cache store.
     */
    public static function githubPrivateKey(): ?string
    {
        $key = Config::getInstance()->github_private_key;

        return filled($key) ? $key : null;
    }

    /**
     * Get a specific configuration value
     */
    public static function get(string $key, mixed $default = null): mixed
    {
        $configs = self::all();

        return $configs[$key] ?? $default;
    }

    /**
     * Update a configuration value
     *
     * @param  mixed  $value
     */
    public static function set(string $key, $value): bool
    {
        $config = Config::getInstance();

        // Validate that the field exists in the fillable array
        if (! in_array($key, $config->getFillable())) {
            return false;
        }

        $success = $config->update([$key => $value]);

        if ($success) {
            self::clearCache();
        }

        return $success;
    }

    /**
     * Update several configuration values in one write, so a settings card
     * saves all its fields or none of them.
     *
     * @param  array<string, mixed>  $values
     */
    public static function setMany(array $values): bool
    {
        $config = Config::getInstance();

        if ($values === [] || array_diff(array_keys($values), $config->getFillable()) !== []) {
            return false;
        }

        $success = $config->update($values);

        if ($success) {
            self::clearCache();
        }

        return $success;
    }

    /**
     * Toggle a boolean configuration value
     */
    public static function toggle(string $key): bool
    {
        $config = Config::getInstance();

        // Only on/off settings can be toggled: negating a timeout or a threshold
        // list would silently replace it with false.
        if (! self::isBoolean($key) || ! in_array($key, $config->getFillable())) {
            return false;
        }

        $currentValue = $config->$key;
        $success = $config->update([$key => ! $currentValue]);

        if ($success) {
            self::clearCache();
        }

        return $success;
    }

    /**
     * Whether the setting is a known on/off switch.
     */
    public static function isBoolean(string $key): bool
    {
        return (self::getMetadata()[$key]['type'] ?? null) === 'boolean';
    }

    /**
     * Clear the configuration cache
     */
    public static function clearCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * Refresh the configuration cache
     */
    public static function refresh(): array
    {
        self::clearCache();

        return self::all();
    }

    /**
     * Get configuration metadata for frontend
     */
    public static function getMetadata(): array
    {
        return [
            'send_monitored_site_email' => [
                'title' => 'Monitored Site Email Notifications',
                'description' => 'Receive email alerts for monitored site status changes',
                'type' => 'boolean',
                'category' => 'notifications',
            ],
            'send_monitored_site_notifications' => [
                'title' => 'Monitored Site Telegram Notifications',
                'description' => 'Receive Telegram alerts for monitored site status changes',
                'type' => 'boolean',
                'category' => 'notifications',
            ],
            'telegram_disabled' => [
                'title' => 'Disable All Telegram Messaging',
                'description' => 'Globally disable all Telegram bot messaging (overrides individual settings)',
                'type' => 'boolean',
                'category' => 'telegram',
            ],
            'url_monitor_timeout_seconds' => [
                'title' => 'URL Monitor Timeout (Seconds)',
                'description' => 'Per-attempt timeout used by URL monitoring checks',
                'type' => 'integer',
                'category' => 'monitoring',
            ],
            'resource_alert_thresholds' => [
                'title' => 'Resource Alert Thresholds (%)',
                'description' => 'CPU/RAM/Disk percentage levels that trigger alerts when crossed (global default; can be overridden per server)',
                'type' => 'array',
                'category' => 'monitoring',
            ],
            'monitoring_telegram_config_id' => [
                'title' => 'Monitoring Alerts Channel',
                'description' => 'Telegram channel for site and server alerts (a site can name its own instead)',
                'type' => 'select',
                'category' => 'monitoring',
            ],
            'resolv_integration' => [
                'title' => 'Resolv Integration',
                'description' => 'Read Resolv tickets on the Ops Board and open a Resolv ticket for each confirmed outage',
                'type' => 'boolean',
                'category' => 'integrations',
            ],
            'github_integration' => [
                'title' => 'Sync GitHub data',
                'description' => 'Read repositories, builds, deploys, pull requests and security alert counts from the GitHub organisation',
                'type' => 'boolean',
                'category' => 'integrations',
            ],
            'ops_board_sounds' => [
                'title' => 'Ops Board sounds',
                'description' => 'Play alert sounds on the Ops Board TV screens; while off, every screen stays silent',
                'type' => 'boolean',
                'category' => 'notifications',
            ],
            'security_alerts' => [
                'title' => 'Security alerts',
                'description' => 'Send new high and critical security findings to the monitoring Telegram channel; while off, they are only marked as seen',
                'type' => 'boolean',
                'category' => 'notifications',
            ],
            'isp_email_sending' => [
                'title' => 'Send ISP outage emails',
                'description' => 'WatchTowerX sends outage emails to ISPs itself, after a preview; while off, the Email ISP link opens a draft in your own mail app',
                'type' => 'boolean',
                'category' => 'notifications',
            ],
        ];
    }
}
