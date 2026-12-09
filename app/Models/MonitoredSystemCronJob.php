<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The latest run of a system cron job wrapped with BeaconX's beaconx-cron,
 * as the agent last reported it. Not a managed resource: rows follow the
 * beacon and go with their system.
 */
class MonitoredSystemCronJob extends Model
{
    public const STATUSES = ['running', 'success', 'failed', 'interrupted'];

    protected $fillable = [
        'monitored_system_id',
        'name',
        'status',
        'started_at',
        'finished_at',
        'duration_ms',
        'exit_code',
        'last_success_at',
        'hostname',
        'schedule',
        'overdue',
        'last_reported_at',
    ];

    protected $casts = [
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
        'duration_ms' => 'integer',
        'exit_code' => 'integer',
        'last_success_at' => 'datetime',
        'overdue' => 'boolean',
        'last_reported_at' => 'datetime',
    ];

    /** @return BelongsTo<MonitoredSystem, $this> */
    public function monitoredSystem(): BelongsTo
    {
        return $this->belongsTo(MonitoredSystem::class);
    }

    /** A run that went wrong, or a schedule the job missed. */
    public function hasProblem(): bool
    {
        return in_array($this->status, ['failed', 'interrupted'], true) || $this->overdue === true;
    }
}
