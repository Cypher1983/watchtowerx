<?php

declare(strict_types=1);

namespace App\Services\MonitoredSystemServices;

use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemCronJob;
use App\Models\MonitoredSystemCronJobDay;
use App\Models\MonitoredSystemCronJobRun;
use Carbon\CarbonInterface;
use Cron\CronExpression;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Records finished cron job runs as history. A run is claimed once through its
 * job's last_run_recorded_at (a conditional update), so the same latest run in
 * several beacons is recorded once, and runs older than one already recorded
 * are skipped. Failed and interrupted runs, and every run of a job that runs
 * hourly or less often, become rows; a frequent job's successful runs are
 * counted per day.
 */
class CronJobRunRecorder
{
    /** A job scheduled more often than this is frequent: its successes are counted per day. */
    private const FREQUENT_BELOW_SECONDS = 3600;

    /**
     * @param  Collection<int, MonitoredSystemCronJob>  $jobs  The system's jobs, by any key
     * @param  list<array{name: string, status: ?string, started_at: ?CarbonInterface, finished_at: ?CarbonInterface, duration_ms: ?int, exit_code: ?int}>  $runs
     * @return int The runs recorded
     */
    public function record(MonitoredSystem $system, Collection $jobs, array $runs): int
    {
        $byName = $jobs->keyBy('name');
        $recorded = 0;

        usort($runs, fn (array $a, array $b): int => $a['started_at'] <=> $b['started_at']);

        foreach ($runs as $run) {
            $job = $byName->get($run['name']);

            if ($job === null || $run['started_at'] === null || ! in_array($run['status'], MonitoredSystemCronJobRun::FINISHED_STATUSES, true)) {
                continue;
            }

            $previous = $job->last_run_recorded_at;

            if (! $this->claim($job, $run['started_at'])) {
                continue;
            }

            if ($run['status'] === 'success' && $this->isFrequent($job, $previous, $run['started_at'])) {
                $this->countSuccess($system, $run);
            } else {
                MonitoredSystemCronJobRun::create([
                    'monitored_system_id' => $system->id,
                    'job_name' => $run['name'],
                    'status' => $run['status'],
                    'started_at' => $run['started_at'],
                    'finished_at' => $run['finished_at'],
                    'duration_ms' => $run['duration_ms'],
                    'exit_code' => $run['exit_code'],
                ]);
            }

            $recorded++;
        }

        return $recorded;
    }

    /** Takes the run for this job unless it, or a later one, was recorded already. */
    private function claim(MonitoredSystemCronJob $job, CarbonInterface $startedAt): bool
    {
        $claimed = MonitoredSystemCronJob::whereKey($job->id)
            ->where(fn ($query) => $query->whereNull('last_run_recorded_at')->orWhere('last_run_recorded_at', '<', $startedAt))
            ->update(['last_run_recorded_at' => $startedAt]) === 1;

        if ($claimed) {
            $job->last_run_recorded_at = Carbon::instance($startedAt);
        }

        return $claimed;
    }

    /**
     * By the job's schedule when it has a valid one, else by the gap since the
     * run recorded before this one.
     */
    private function isFrequent(MonitoredSystemCronJob $job, ?CarbonInterface $previous, CarbonInterface $startedAt): bool
    {
        $interval = $this->scheduleInterval($job->schedule, $startedAt);

        if ($interval !== null) {
            return $interval < self::FREQUENT_BELOW_SECONDS;
        }

        return $previous !== null && $previous->diffInSeconds($startedAt) < self::FREQUENT_BELOW_SECONDS;
    }

    /** Seconds between the schedule's next two runs after the start, or null when it does not parse. */
    private function scheduleInterval(?string $schedule, CarbonInterface $from): ?int
    {
        if ($schedule === null || ! CronExpression::isValidExpression($schedule)) {
            return null;
        }

        try {
            $cron = new CronExpression($schedule);
            $first = $cron->getNextRunDate($from->toDateTimeImmutable(), 0, true);
            $second = $cron->getNextRunDate($first, 1);

            return $second->getTimestamp() - $first->getTimestamp();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Adds a successful run to its day. The beacon holds its system's row lock,
     * so one system's runs are counted one beacon at a time.
     *
     * @param  array{name: string, started_at: ?CarbonInterface, duration_ms: ?int}  $run
     */
    private function countSuccess(MonitoredSystem $system, array $run): void
    {
        $day = MonitoredSystemCronJobDay::createOrFirst(
            ['monitored_system_id' => $system->id, 'job_name' => $run['name'], 'date' => $run['started_at']?->toDateString()],
            ['successes' => 0, 'total_duration_ms' => 0],
        );

        $duration = $run['duration_ms'];

        $day->forceFill([
            'successes' => $day->successes + 1,
            'total_duration_ms' => $day->total_duration_ms + ($duration ?? 0),
            'shortest_ms' => $duration === null ? $day->shortest_ms : min($duration, $day->shortest_ms ?? $duration),
            'longest_ms' => $duration === null ? $day->longest_ms : max($duration, $day->longest_ms ?? $duration),
        ])->save();
    }
}
