<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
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
        'last_run_recorded_at',
        'hostname',
        'schedule',
        'overdue',
        'last_reported_at',
        'alerted_problem',
        'alerted_run_at',
    ];

    protected $casts = [
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
        'duration_ms' => 'integer',
        'exit_code' => 'integer',
        'last_success_at' => 'datetime',
        'last_run_recorded_at' => 'datetime',
        'overdue' => 'boolean',
        'last_reported_at' => 'datetime',
        'alerted_run_at' => 'datetime',
    ];

    /** @return BelongsTo<MonitoredSystem, $this> */
    public function monitoredSystem(): BelongsTo
    {
        return $this->belongsTo(MonitoredSystem::class);
    }

    /**
     * The jobs problem() names a problem for, as a query.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeWithProblem(Builder $query): Builder
    {
        // Qualified: the query may join monitored_systems, which has a status too.
        return $query->where(fn (Builder $query) => $query
            ->whereIn($this->qualifyColumn('status'), ['failed', 'interrupted'])
            ->orWhere($this->qualifyColumn('overdue'), true));
    }

    /**
     * failed or interrupted for a run that went wrong, overdue for a missed
     * schedule, null when the job is fine. A failed run outranks a missed
     * schedule: the job did run, and its failure is the news.
     */
    public function problem(): ?string
    {
        if (in_array($this->status, ['failed', 'interrupted'], true)) {
            return $this->status;
        }

        return $this->overdue === true ? 'overdue' : null;
    }
}
