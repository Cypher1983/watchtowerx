<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Config extends Model
{
    use Audited;
    use HasFactory;

    /**
     * The one settings row is created on first use, not by anyone's choice:
     * only its changes are recorded.
     *
     * @return list<string>
     */
    public function auditEvents(): array
    {
        return ['updated'];
    }

    protected $fillable = [
        'send_monitored_site_email',
        'send_monitored_site_notifications',
        'telegram_disabled',
        'url_monitor_timeout_seconds',
        'beacon_silence_threshold_minutes',
        'resource_alert_thresholds',
        'monitoring_telegram_config_id',
        'resolv_integration',
        'resolv_base_url',
        'resolv_api_key',
        'github_integration',
        'github_organisation',
        'github_app_id',
        'github_installation_id',
        'github_private_key',
        'github_private_key_uploaded_at',
        'github_permissions',
        'ops_board_sounds',
        'ops_board_idle_minutes',
        'ops_board_idle_url',
        'security_alerts',
        'isp_email_sending',
    ];

    protected $hidden = ['resolv_api_key', 'github_private_key'];

    /** Defaults for a new row, matching the columns' own (which create() does not read back). */
    protected $attributes = [
        'ops_board_sounds' => true,
    ];

    protected $casts = [
        'send_monitored_site_email' => 'boolean',
        'send_monitored_site_notifications' => 'boolean',
        'telegram_disabled' => 'boolean',
        'url_monitor_timeout_seconds' => 'integer',
        'beacon_silence_threshold_minutes' => 'integer',
        'resource_alert_thresholds' => 'array',
        'monitoring_telegram_config_id' => 'integer',
        'resolv_integration' => 'boolean',
        'resolv_api_key' => 'encrypted',
        'github_integration' => 'boolean',
        'github_app_id' => 'integer',
        'github_installation_id' => 'integer',
        'github_private_key' => 'encrypted',
        'github_private_key_uploaded_at' => 'datetime',
        'github_permissions' => 'array',
        'ops_board_sounds' => 'boolean',
        'ops_board_idle_minutes' => 'integer',
        'security_alerts' => 'boolean',
        'isp_email_sending' => 'boolean',
    ];

    /**
     * Get the single config instance (singleton pattern)
     */
    public static function getInstance(): self
    {
        $config = self::first();

        if (! $config) {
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

        if (! in_array($key, $config->getFillable())) {
            return false;
        }

        return $config->update([$key => $value]);
    }

    /**
     * The Telegram channel site and server alerts go to unless a site names its own.
     *
     * @return BelongsTo<TelegramConfig, $this>
     */
    public function monitoringTelegramConfig(): BelongsTo
    {
        return $this->belongsTo(TelegramConfig::class, 'monitoring_telegram_config_id');
    }
}
