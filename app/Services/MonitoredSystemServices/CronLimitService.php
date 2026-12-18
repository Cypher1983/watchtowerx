<?php

declare(strict_types=1);

namespace App\Services\MonitoredSystemServices;

use App\Jobs\SendCronLimitAlertJob;
use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemCronJob;
use App\Models\MonitoredSystemCronJobEvent;
use Carbon\CarbonInterface;

/**
 * The cron job checks that do not wait for a beacon, run by cron:check-limits:
 * a job that has not succeeded within its must-succeed limit (a quiet failure,
 * a job no longer reported or removed from the crontab), and a run that takes
 * too long: past the job's longest run, or three times its usual time when it
 * has none. Each is claimed once with a conditional update and recorded on the
 * timeline; muted jobs are claimed but not alerted. One alert per system.
 */
class CronLimitService
{
    /** A run is too long at this many times the job's usual successful run. */
    public const USUAL_MULTIPLE = 3;

    /** Successful runs needed before the usual time means anything. */
    public const MIN_SAMPLES = 5;

    /** Runs shorter than this are never too long by the usual-time rule. */
    private const MIN_LONG_RUN_MS = 60_000;

    /** The successful runs the usual time is taken from. */
    private const USUAL_DAYS = 30;

    private const MS_PER_MINUTE = 60_000;

    /**
     * @return int The systems an alert was queued for
     */
    public function check(CarbonInterface $now): int
    {
        $queued = 0;

        $jobs = MonitoredSystemCronJob::query()
            ->whereHas('monitoredSystem', fn ($query) => $query->where('is_active', true))
            ->with('monitoredSystem')
            ->get()
            ->groupBy('monitored_system_id');

        foreach ($jobs as $systemJobs) {
            $system = $systemJobs->first()->monitoredSystem;
            $usual = $this->usualDurations($system, $now);
            $problems = [];
            $recovered = [];

            foreach ($systemJobs as $job) {
                foreach ($this->changes($job, $now, $usual[$job->name] ?? null) as [$kind, $description]) {
                    if ($job->muted) {
                        continue;
                    }

                    if ($kind === 'recovered') {
                        $recovered[] = $job->label();
                    } else {
                        $problems[] = ['name' => $job->label(), 'description' => $description];
                    }
                }
            }

            if ($problems !== [] || $recovered !== []) {
                SendCronLimitAlertJob::dispatch($system, $problems, $recovered);
                $queued++;
            }
        }

        return $queued;
    }

    /**
     * The changes claimed for one job now.
     *
     * @return list<array{0: string, 1: string}> [kind, description]
     */
    private function changes(MonitoredSystemCronJob $job, CarbonInterface $now, ?int $usualMs): array
    {
        $changes = [];

        $mustSucceed = $this->mustSucceed($job, $now);

        if ($mustSucceed !== null) {
            $changes[] = $mustSucceed;
        }

        $longRun = $this->longRun($job, $now, $usualMs);

        if ($longRun !== null) {
            $changes[] = $longRun;
        }

        return $changes;
    }

    /**
     * @return array{0: string, 1: string}|null
     */
    private function mustSucceed(MonitoredSystemCronJob $job, CarbonInterface $now): ?array
    {
        $hours = $job->must_succeed_within_hours;
        $alertedAt = $job->must_succeed_alerted_at;

        if ($hours === null) {
            // The limit was removed: forget an alert without announcing anything.
            if ($alertedAt !== null) {
                $this->claim($job, 'must_succeed_alerted_at', $alertedAt, null);
            }

            return null;
        }

        $since = $job->last_success_at ?? $job->created_at;
        $late = $since !== null && $since->lessThan($now->copy()->subHours($hours));

        if ($late && $alertedAt === null) {
            if (! $this->claim($job, 'must_succeed_alerted_at', null, $now)) {
                return null;
            }

            $description = $job->last_success_at === null
                ? "has not succeeded since it was first reported (limit {$hours} h)"
                : sprintf('has not succeeded for %d h (limit %d h)', (int) $job->last_success_at->diffInHours($now), $hours);
            $this->record($job, 'not_succeeded', $description, $now);

            return ['not_succeeded', $description];
        }

        if (! $late && $alertedAt !== null && $this->claim($job, 'must_succeed_alerted_at', $alertedAt, null)) {
            $this->record($job, 'recovered', 'succeeded again', $now);

            return ['recovered', 'succeeded again'];
        }

        return null;
    }

    /**
     * A run past its limit: still running (stuck) or finished (slow). Each run
     * is alerted once, whichever it was first seen as.
     *
     * @return array{0: string, 1: string}|null
     */
    private function longRun(MonitoredSystemCronJob $job, CarbonInterface $now, ?int $usualMs): ?array
    {
        $startedAt = $job->started_at;

        if ($startedAt === null) {
            return null;
        }

        $limitMs = $job->max_run_minutes !== null
            ? $job->max_run_minutes * self::MS_PER_MINUTE
            : ($usualMs !== null ? max(self::MIN_LONG_RUN_MS, $usualMs * self::USUAL_MULTIPLE) : null);

        if ($limitMs === null) {
            return null;
        }

        $running = $job->status === 'running';
        $tookMs = $running ? (int) $startedAt->diffInMilliseconds($now) : $job->duration_ms;

        if ($tookMs === null || $tookMs <= $limitMs) {
            return null;
        }

        $alerted = $job->long_run_alerted_run_at;

        if ($alerted !== null && $alerted->equalTo($startedAt)) {
            return null;
        }

        if (! $this->claim($job, 'long_run_alerted_run_at', $alerted, $startedAt)) {
            return null;
        }

        $limit = $job->max_run_minutes !== null
            ? "limit {$this->minutes($limitMs)}"
            : "usually {$this->minutes((int) $usualMs)}";
        $description = $running
            ? "still running after {$this->minutes($tookMs)} ({$limit})"
            : "took {$this->minutes($tookMs)} ({$limit})";
        $this->record($job, 'long_run', $description, $now);

        return ['long_run', $description];
    }

    /**
     * The average successful run of each job over USUAL_DAYS, from the runs
     * kept one by one and the frequent jobs' daily counts; null with fewer
     * than MIN_SAMPLES runs.
     *
     * @return array<string, ?int>
     */
    private function usualDurations(MonitoredSystem $system, CarbonInterface $now): array
    {
        $since = $now->copy()->subDays(self::USUAL_DAYS);
        $totals = [];

        $runs = $system->cronJobRuns()
            ->where('status', 'success')
            ->where('started_at', '>=', $since)
            ->whereNotNull('duration_ms')
            ->get(['job_name', 'duration_ms']);

        foreach ($runs as $run) {
            $totals[$run->job_name] ??= [0, 0];
            $totals[$run->job_name][0] += (int) $run->duration_ms;
            $totals[$run->job_name][1]++;
        }

        $days = $system->cronJobDays()
            ->where('date', '>=', $since->toDateString())
            ->get(['job_name', 'successes', 'total_duration_ms']);

        foreach ($days as $day) {
            $totals[$day->job_name] ??= [0, 0];
            $totals[$day->job_name][0] += $day->total_duration_ms;
            $totals[$day->job_name][1] += $day->successes;
        }

        return array_map(
            fn (array $total): ?int => $total[1] >= self::MIN_SAMPLES ? intdiv($total[0], $total[1]) : null,
            $totals,
        );
    }

    /** Sets a state column only if it still holds what this check read. */
    private function claim(MonitoredSystemCronJob $job, string $column, ?CarbonInterface $expected, ?CarbonInterface $value): bool
    {
        $claimed = MonitoredSystemCronJob::whereKey($job->id)
            ->where(fn ($query) => $expected === null ? $query->whereNull($column) : $query->where($column, $expected))
            ->update([$column => $value]) === 1;

        if ($claimed) {
            $job->forceFill([$column => $value])->syncOriginal();
        }

        return $claimed;
    }

    private function record(MonitoredSystemCronJob $job, string $type, string $detail, CarbonInterface $now): void
    {
        MonitoredSystemCronJobEvent::create([
            'monitored_system_id' => $job->monitored_system_id,
            'job_name' => $job->name,
            'type' => $type,
            'detail' => $type === 'recovered' ? null : $detail,
            'occurred_at' => $now,
        ]);
    }

    private function minutes(int $ms): string
    {
        $minutes = (int) round($ms / self::MS_PER_MINUTE);

        return $minutes < 60 ? "{$minutes} min" : sprintf('%d h %02d min', intdiv($minutes, 60), $minutes % 60);
    }
}
