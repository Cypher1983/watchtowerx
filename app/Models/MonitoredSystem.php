<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;

class MonitoredSystem extends Model
{
    use HasFactory, SoftDeletes;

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
        'env_type'
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'is_online' => 'boolean',
        'last_checked_at' => 'datetime',
        'last_downtime_at' => 'datetime',
        'response_times' => 'array',
        'uptime_30d' => 'decimal:2',
        'deleted_at' => 'datetime',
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

    /**
     * Get the ISP that this monitored system belongs to
     */
    public function isp()
    {
        return $this->belongsTo(Isp::class);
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
     * Update active status and log the change
     */
    public function updateActiveStatus(bool $isActive): void
    {
        if ($this->is_active !== $isActive) {
            $this->update(['is_active' => $isActive]);
            $this->logActiveStateChange($isActive);
        }
    }
}
