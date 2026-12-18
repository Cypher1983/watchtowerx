<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A system's BeaconX reports summarised for one finished hour. Derived from the
 * health logs by health:rollup-hours; safe to rebuild at any time.
 */
class MonitoredSystemHealthHour extends Model
{
    protected $fillable = [
        'monitored_system_id',
        'hour_start',
        'reports',
        'cpu_avg',
        'cpu_max',
        'ram_avg',
        'ram_max',
        'disk_avg',
        'disk_max',
        'pending_jobs_max',
        'failed_jobs_max',
        'sessions_max',
        'response_ms_avg',
        'response_ms_max',
        'db_latency_ms_avg',
        'db_latency_ms_max',
        'db_connections_pct_max',
        'rx_bytes',
        'tx_bytes',
        'network_seconds',
        'reboots',
        'last_reboot_at',
    ];

    protected $casts = [
        'hour_start' => 'datetime',
        'reports' => 'integer',
        'cpu_avg' => 'decimal:2',
        'cpu_max' => 'decimal:2',
        'ram_avg' => 'decimal:2',
        'ram_max' => 'decimal:2',
        'disk_avg' => 'decimal:2',
        'disk_max' => 'decimal:2',
        'pending_jobs_max' => 'integer',
        'failed_jobs_max' => 'integer',
        'sessions_max' => 'integer',
        'response_ms_avg' => 'decimal:2',
        'response_ms_max' => 'decimal:2',
        'db_latency_ms_avg' => 'decimal:2',
        'db_latency_ms_max' => 'decimal:2',
        'db_connections_pct_max' => 'decimal:2',
        'rx_bytes' => 'integer',
        'tx_bytes' => 'integer',
        'network_seconds' => 'integer',
        'reboots' => 'integer',
        'last_reboot_at' => 'datetime',
    ];

    /** @return BelongsTo<MonitoredSystem, $this> */
    public function monitoredSystem(): BelongsTo
    {
        return $this->belongsTo(MonitoredSystem::class);
    }
}
