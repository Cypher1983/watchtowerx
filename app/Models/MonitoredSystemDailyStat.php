<?php

declare(strict_types=1);

namespace App\Models;

use App\Services\MonitoredSystemServices\UptimeMeasurement;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A system's rolled-up statistics for one finished day. Derived from raw
 * history by stats:rollup; safe to rebuild at any time.
 */
class MonitoredSystemDailyStat extends Model
{
    protected $fillable = [
        'monitored_system_id',
        'date',
        'observed_seconds',
        'down_seconds',
        'http_down_seconds',
        'beacon_down_seconds',
        'http_checks',
        'http_failed_checks',
        'beacons',
        'confirmed_silences',
        'silences',
        'avg_response_time_ms',
        'max_response_time_ms',
    ];

    protected $casts = [
        'date' => 'date',
        'observed_seconds' => 'integer',
        'down_seconds' => 'integer',
        'http_down_seconds' => 'integer',
        'beacon_down_seconds' => 'integer',
        'http_checks' => 'integer',
        'http_failed_checks' => 'integer',
        'beacons' => 'integer',
        'confirmed_silences' => 'integer',
        'silences' => 'integer',
        'avg_response_time_ms' => 'decimal:2',
        'max_response_time_ms' => 'integer',
    ];

    /** @return BelongsTo<MonitoredSystem, $this> */
    public function monitoredSystem(): BelongsTo
    {
        return $this->belongsTo(MonitoredSystem::class);
    }

    public function measurement(): UptimeMeasurement
    {
        return new UptimeMeasurement(
            $this->observed_seconds,
            $this->down_seconds,
            $this->http_down_seconds,
            $this->beacon_down_seconds,
        );
    }
}
