<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;

class MonitoredSystem extends Model
{
    use HasFactory, SoftDeletes;

    private const UPTIME_BASELINE_MIN_CHECKS = 12;
    private const UPTIME_BASELINE_MIN_SECONDS = 86400;

    protected $fillable = [
        'name',
        'url',
        'type',
        'status',
        'uptime_30d',
        'notes',
        'is_active',
        'is_online',
        'last_checked_at',
        'last_downtime_at',
        'consecutive_failures',
        'response_times',
        'isp_id',
        'env_type',
        'last_alert_sent_at',
        'enable_cron_monitoring',
        'http_checks_enabled',
        'enable_beaconx_monitoring',
        'beacon_alerts_enabled',
        'verify_ssl',
        'api_token',
        'last_beacon_at',
        'resource_alert_thresholds',
        'db_type',
        'telegram_config_id',
        'maintenance_starts_at',
        'maintenance_ends_at',
        'maintenance_suppress_alerts',
        'maintenance_suppress_status_flips',
        'beacon_silence_threshold_minutes',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'is_online' => 'boolean',
        'last_checked_at' => 'datetime',
        'last_downtime_at' => 'datetime',
        'last_alert_sent_at' => 'datetime',
        'response_times' => 'array',
        'uptime_30d' => 'decimal:2',
        'deleted_at' => 'datetime',
        'enable_cron_monitoring' => 'boolean',
        'http_checks_enabled' => 'boolean',
        'enable_beaconx_monitoring' => 'boolean',
        'beacon_alerts_enabled' => 'boolean',
        'verify_ssl' => 'boolean',
        'last_beacon_at' => 'datetime',
        'resource_alert_thresholds' => 'array',
        'maintenance_starts_at' => 'datetime',
        'maintenance_ends_at' => 'datetime',
        'maintenance_suppress_alerts' => 'boolean',
        'maintenance_suppress_status_flips' => 'boolean',
        'beacon_silence_threshold_minutes' => 'integer',
    ];

    public function uptimeLogs()
    {
        return $this->hasMany(UptimeLog::class, 'system_id');
    }

    public function alerts()
    {
        return $this->hasMany(Alert::class, 'system_id');
    }

    public function statusLogs()
    {
        return $this->hasMany(MonitoredSystemStatusLog::class, 'monitored_system_id');
    }

    public function activeLogs()
    {
        return $this->hasMany(MonitoredSystemActiveLog::class, 'monitored_system_id');
    }

    public function errors()
    {
        return $this->hasMany(Error::class, 'system_id');
    }

    public function healthLogs()
    {
        return $this->hasMany(HealthLog::class);
    }

    public function alertContacts()
    {
        return $this->belongsToMany(AlertContact::class);
    }

    /**
     * Get the ISP that this monitored system belongs to
     */
    public function isp()
    {
        return $this->belongsTo(Isp::class);
    }

    public function telegramConfig()
    {
        return $this->belongsTo(TelegramConfig::class);
    }

    /**
     * Add a response time to the collection (keep last 10)
     */
    public function addResponseTime(float $responseTime): void
    {
        $times = $this->response_times ?? [];
        array_unshift($times, $responseTime);

        // Keep only the last 10 response times
        if (count($times) > 10) {
            $times = array_slice($times, 0, 10);
        }

        $this->response_times = $times;
    }

    /**
     * Get average response time
     */
    public function averageResponseTime(): float
    {
        if (empty($this->response_times)) {
            return 0;
        }

        return array_sum($this->response_times) / count($this->response_times);
    }

    /**
     * Mark site as online
     */
    public function markOnline(float $responseTime): void
    {
        $this->update([
            'is_online' => true,
            'consecutive_failures' => 0,
            'last_checked_at' => now(),
            'status' => 'Up',
        ]);

        $this->addResponseTime($responseTime);
        $this->save();
    }

    /**
     * Mark site as offline
     */
    public function markOffline(): void
    {
        $wasOnline = $this->is_online;
        $this->update([
            'is_online' => false,
            'consecutive_failures' => $this->consecutive_failures + 1,
            'last_checked_at' => now(),
            'last_downtime_at' => $wasOnline ? now() : $this->last_downtime_at,
        ]);
    }

    /**
     * Log an active state change
     */
    public function logActiveStateChange(bool $isActive): void
    {
        $this->activeLogs()->create([
            'changed_at' => now(),
            'is_active' => $isActive,
        ]);
    }

    /**
     * Update uptime cache for this system
     */
    public function updateUptimeCache(): void
    {
        $thirtyDaysAgo = now()->subDays(30);
        $logs = $this->statusLogs()
            ->where('checked_at', '>=', $thirtyDaysAgo)
            ->orderBy('checked_at')
            ->get(['status', 'checked_at']);

        if ($logs->isEmpty()) {
            $this->uptime_30d = null;
            $this->save();
            return;
        }

        $firstLog = $logs->first();
        $lastLog = $logs->last();
        $observedSeconds = $firstLog->checked_at->diffInSeconds($lastLog->checked_at);

        if ($logs->count() < self::UPTIME_BASELINE_MIN_CHECKS || $observedSeconds < self::UPTIME_BASELINE_MIN_SECONDS) {
            $this->uptime_30d = null;
            $this->save();
            return;
        }

        $totalTime = 30 * 24 * 60 * 60; // 30 days in seconds
        $upTime = 0;

        // If the first log is after 30 days ago, assume the site was in that state from 30 days ago
        if ($firstLog->checked_at->isAfter($thirtyDaysAgo)) {
            $initialPeriod = $thirtyDaysAgo->diffInSeconds($firstLog->checked_at);
            if ($firstLog->status === 'Up') {
                $upTime += $initialPeriod;
            }
        }

        // Calculate time spent in each status between consecutive checks
        for ($i = 0; $i < $logs->count() - 1; $i++) {
            $current = $logs[$i];
            $next = $logs[$i + 1];
            $interval = $current->checked_at->diffInSeconds($next->checked_at);
            if ($current->status === 'Up') {
                $upTime += $interval;
            }
        }

        // Add time from last check to now
        $lastCheck = $lastLog;
        $lastInterval = $lastCheck->checked_at->diffInSeconds(now());
        if ($lastCheck->status === 'Up') {
            $upTime += $lastInterval;
        }

        $this->uptime_30d = round(($upTime / $totalTime) * 100, 2);
        $this->save();
    }

    /**
     * Generate a new API token for this monitored system
     */
    public function generateApiToken(): string
    {
        $token = 'ms_' . $this->id . '_' . \Illuminate\Support\Str::random(64);
        $this->update(['api_token' => $token]);
        return $token;
    }

    /**
     * Update the last beacon timestamp
     */
    public function updateLastBeacon(): void
    {
        $this->update(['last_beacon_at' => now()]);
    }

    /**
     * Check if the API token is valid
     */
    public function hasValidToken(string $token): bool
    {
        return $this->api_token === $token;
    }

    public function isInMaintenance(): bool
    {
        if (!$this->maintenance_starts_at || !$this->maintenance_ends_at) {
            return false;
        }

        return now()->between($this->maintenance_starts_at, $this->maintenance_ends_at);
    }
}
