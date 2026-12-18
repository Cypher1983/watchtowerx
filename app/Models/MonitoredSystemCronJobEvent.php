<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Something that happened to a reported cron job: a failed or interrupted run,
 * a missed schedule, or its recovery. Written once per change, when the
 * change is claimed (see CronJobAlertService), never edited.
 */
class MonitoredSystemCronJobEvent extends Model
{
    public const TYPES = ['failed', 'interrupted', 'overdue', 'not_succeeded', 'long_run', 'recovered'];

    protected $fillable = [
        'monitored_system_id',
        'job_name',
        'type',
        'detail',
        'occurred_at',
    ];

    protected $casts = [
        'occurred_at' => 'datetime',
    ];

    /** @return BelongsTo<MonitoredSystem, $this> */
    public function monitoredSystem(): BelongsTo
    {
        return $this->belongsTo(MonitoredSystem::class);
    }
}
