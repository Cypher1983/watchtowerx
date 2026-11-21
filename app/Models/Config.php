<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Config extends Model
{
    use HasFactory;

    protected $fillable = [
        'send_monitored_site_email',
        'send_monitored_site_notifications',
        'telegram_disabled',
        'url_monitor_timeout_seconds',
        'beacon_silence_threshold_minutes',
        'resource_alert_thresholds',
    ];

    protected $casts = [
        'send_monitored_site_email' => 'boolean',
        'send_monitored_site_notifications' => 'boolean',
        'telegram_disabled' => 'boolean',
        'url_monitor_timeout_seconds' => 'integer',
        'beacon_silence_threshold_minutes' => 'integer',
        'resource_alert_thresholds' => 'array',
    ];

    /**
     * Get the single config instance (singleton pattern)
     */
    public static function getInstance(): self
    {
        $config = self::first();

        if (!$config) {
            $config = self::create([
                'send_monitored_site_email' => true,
                'send_monitored_site_notifications' => true,
                'telegram_disabled' => false,
                'url_monitor_timeout_seconds' => 15,
            ]);
        }

        return $config;
    }

    /**
     * Get all config values as an array
     */
    public function toConfigArray(): array
    {
        return $this->only($this->getFillable());
    }

    /**
     * Static method to get all config values as an array
     */
    public static function getAllValues(): array
    {
        return self::getInstance()->toConfigArray();
    }

    /**
     * Get a specific config value
     */
    public static function getValue(string $key, mixed $default = null): mixed
    {
        $config = self::getInstance();
        return $config->$key ?? $default;
    }

    /**
     * Set a specific config value
     */
    public static function setValue(string $key, $value): bool
    {
        $config = self::getInstance();

        if (!in_array($key, $config->getFillable())) {
            return false;
        }

        return $config->update([$key => $value]);
    }
}
