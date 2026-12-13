<?php

declare(strict_types=1);

namespace App\Services\MonitoredSystemServices;

use App\Jobs\SendEscalationJob;
use App\Models\MonitoredSystem;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * Pages the people on call about an outage nobody acknowledged within its
 * environment's limit (Settings › Alerts by environment). Once per outage: the
 * claim on escalated_at is a conditional update, so overlapping runs page once.
 */
class EscalationService
{
    public function __construct(
        private readonly AlertPolicy $policy,
    ) {}

    /**
     * Claims every outage now due and queues its page.
     *
     * @return int The outages escalated
     */
    public function escalateDue(): int
    {
        $escalated = 0;

        MonitoredSystem::where('is_active', true)
            ->where('is_online', false)
            ->whereNotNull('last_downtime_at')
            ->get()
            ->each(function (MonitoredSystem $system) use (&$escalated): void {
                $minutes = $this->dueAfter($system);

                if ($minutes !== null && $this->claim($system)) {
                    SendEscalationJob::dispatch($system, $minutes);
                    $escalated++;
                }
            });

        return $escalated;
    }

    /**
     * The environment's limit when this outage has passed it and still needs a
     * page; null otherwise.
     */
    public function dueAfter(MonitoredSystem $system): ?int
    {
        $minutes = $this->policy->escalateAfterMinutes($system);

        if ($minutes === null
            || $system->is_online !== false
            || $system->last_downtime_at === null
            || $system->isOutageAcknowledged()
            || $system->isOutageEscalated()
            || ($system->isInMaintenance() && $system->maintenance_suppress_alerts)) {
            return null;
        }

        return $system->last_downtime_at->lessThanOrEqualTo(now()->subMinutes($minutes)) ? $minutes : null;
    }

    /**
     * The active users on call who may see this system.
     *
     * @return Collection<int, User>
     */
    public function onCallFor(MonitoredSystem $system): Collection
    {
        return User::active()
            ->where('on_call', true)
            ->orderBy('name')
            ->get()
            ->filter(fn (User $user) => Gate::forUser($user)->allows('view', $system))
            ->values();
    }

    private function claim(MonitoredSystem $system): bool
    {
        $claimed = MonitoredSystem::whereKey($system->id)
            ->where(fn (Builder $query) => $query->whereNull('escalated_at')->orWhere('escalated_at', '<', $system->last_downtime_at))
            ->update(['escalated_at' => now()]) === 1;

        if ($claimed) {
            $system->escalated_at = now();
        }

        return $claimed;
    }
}
