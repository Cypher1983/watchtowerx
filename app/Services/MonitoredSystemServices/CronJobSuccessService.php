<?php

declare(strict_types=1);

namespace App\Services\MonitoredSystemServices;

use App\Models\MonitoredSystemCronJob;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Picks the successful runs to announce for jobs with notify on success: each
 * run once (claimed by its start with a conditional update), only one that
 * finished recently, so turning the setting on does not announce an old run,
 * and never for a muted job.
 */
class CronJobSuccessService
{
    /** A success that finished longer ago than this is not announced. */
    public const RECENT_MINUTES = 60;

    /**
     * @param  iterable<MonitoredSystemCronJob>  $jobs
     * @return Collection<int, MonitoredSystemCronJob>
     */
    public function claim(iterable $jobs, CarbonInterface $now): Collection
    {
        $claimed = collect();

        foreach ($jobs as $job) {
            if ($this->announceable($job, $now) && $this->claimRun($job)) {
                $claimed->push($job);
            }
        }

        return $claimed;
    }

    private function announceable(MonitoredSystemCronJob $job, CarbonInterface $now): bool
    {
        $startedAt = $job->started_at;

        if (! $job->notify_on_success || $job->muted || $job->status !== 'success' || $startedAt === null) {
            return false;
        }

        $finishedAt = $job->finished_at ?? $startedAt;

        if ($finishedAt->lessThan($now->copy()->subMinutes(self::RECENT_MINUTES))) {
            return false;
        }

        $announced = $job->success_notified_run_at;

        return $announced === null || ! $announced->equalTo($startedAt);
    }

    private function claimRun(MonitoredSystemCronJob $job): bool
    {
        $announced = $job->success_notified_run_at;

        $claimed = MonitoredSystemCronJob::whereKey($job->id)
            ->where(fn ($query) => $announced === null
                ? $query->whereNull('success_notified_run_at')
                : $query->where('success_notified_run_at', $announced))
            ->update(['success_notified_run_at' => $job->started_at]) === 1;

        if ($claimed) {
            $job->forceFill(['success_notified_run_at' => $job->started_at])->syncOriginal();
        }

        return $claimed;
    }
}
