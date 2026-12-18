<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\Audited;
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
    use Audited;

    public const STATUSES = ['running', 'success', 'failed', 'interrupted'];

    public const CRITICALITIES = ['low', 'normal', 'high', 'critical'];

    /** The settings people edit on the site page; the rest follows the beacon. */
    public const SETTINGS = [
        'display_name',
        'owner',
        'criticality',
        'notify_on_success',
        'must_succeed_within_hours',
        'max_run_minutes',
        'muted',
    ];

    protected $fillable = [
        'monitored_system_id',
        'name',
        'display_name',
        'owner',
        'criticality',
        'notify_on_success',
        'must_succeed_within_hours',
        'max_run_minutes',
        'muted',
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
        'must_succeed_alerted_at',
        'long_run_alerted_run_at',
        'success_notified_run_at',
    ];

    protected $casts = [
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
        'duration_ms' => 'integer',
        'exit_code' => 'integer',
        'last_success_at' => 'datetime',
        'last_run_recorded_at' => 'datetime',
        'overdue' => 'boolean',
        'notify_on_success' => 'boolean',
        'must_succeed_within_hours' => 'integer',
        'max_run_minutes' => 'integer',
        'muted' => 'boolean',
        'last_reported_at' => 'datetime',
        'alerted_run_at' => 'datetime',
        'must_succeed_alerted_at' => 'datetime',
        'long_run_alerted_run_at' => 'datetime',
        'success_notified_run_at' => 'datetime',
    ];

    /**
     * Only people's edits of the settings are recorded; the beacon's writes
     * have no signed-in user, and the job's row goes with its system.
     *
     * @return list<string>
     */
    public function auditEvents(): array
    {
        return ['updated'];
    }

    /** @return list<string> */
    public function auditIgnored(): array
    {
        return array_values(array_diff(array_keys($this->getAttributes()), self::SETTINGS));
    }

    /** The name people gave the job, else the name it runs under. */
    public function label(): string
    {
        return $this->display_name ?: $this->name;
    }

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
