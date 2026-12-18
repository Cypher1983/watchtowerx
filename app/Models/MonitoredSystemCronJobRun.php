<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One recorded run of a system cron job: a failed or interrupted run, or any
 * run of a job that runs hourly or less often. History: never updated or deleted.
 */
class MonitoredSystemCronJobRun extends Model
{
    public const FINISHED_STATUSES = ['success', 'failed', 'interrupted'];

    protected $fillable = [
        'monitored_system_id',
        'job_name',
        'status',
        'started_at',
        'finished_at',
        'duration_ms',
        'exit_code',
    ];

    protected $casts = [
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
        'duration_ms' => 'integer',
        'exit_code' => 'integer',
    ];

    /** @return BelongsTo<MonitoredSystem, $this> */
    public function monitoredSystem(): BelongsTo
    {
        return $this->belongsTo(MonitoredSystem::class);
    }
}
