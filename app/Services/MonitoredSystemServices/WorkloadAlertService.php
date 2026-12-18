<?php

declare(strict_types=1);

namespace App\Services\MonitoredSystemServices;

use App\Models\MonitoredSystem;
use Illuminate\Support\Facades\Cache;

/**
 * Turns a beacon's queue and database figures into changes worth an alert:
 * a condition alerts once when it starts and once when it clears, and new
 * failed jobs alert at most once per cooldown. State lives in the cache like
 * the resource threshold latches; Cache::add makes each claim atomic, so
 * concurrent beacons alert a change once.
 */
class WorkloadAlertService
{
    public const DATABASE_DOWN = 'database_down';

    public const DATABASE_CONNECTIONS = 'database_connections';

    public const QUEUE_BACKLOG = 'queue_backlog';

    public const FAILED_JOBS = 'failed_jobs';

    /** Connections in use, as a share of the server's maximum, that alert. */
    public const CONNECTIONS_ALERT_PCT = 90;

    /** Below this the connections condition clears, so a figure hovering at the line alerts once. */
    private const CONNECTIONS_CLEAR_PCT = 80;

    /** Jobs waiting in the queue that alert. */
    public const BACKLOG_ALERT_JOBS = 1000;

    /** Below this the backlog condition clears. */
    private const BACKLOG_CLEAR_JOBS = 500;

    /** At most one new-failed-jobs alert per system in this window. */
    private const FAILED_JOBS_COOLDOWN_MINUTES = 60;

    /**
     * How long a raised condition stays claimed. Cache::add is atomic only with a
     * lifetime; a condition still on after this alerts again, a monthly reminder.
     */
    private const LATCH_DAYS = 30;

    private const SETTLE_LOCK_SECONDS = 10;

    /** How long the last failed-jobs count is remembered between beacons. */
    private const FAILED_COUNT_TTL_DAYS = 7;

    /**
     * Claims the changes in one beacon's report.
     *
     * @param  array{database?: mixed, pending_jobs?: mixed, failed_jobs?: mixed}  $report
     * @return array{problems: list<array{condition: string, description: string}>, recovered: list<array{condition: string, description: string}>}
     */
    public function claimChanges(MonitoredSystem $system, array $report): array
    {
        $problems = [];
        $recovered = [];

        foreach ($this->states($report) as $condition => $state) {
            // Null: the report says nothing about this condition, so nothing changes.
            if ($state === null) {
                continue;
            }

            $key = $this->key($system, $condition);

            if ($state['on'] && Cache::add($key, true, now()->addDays(self::LATCH_DAYS))) {
                $problems[] = ['condition' => $condition, 'description' => $state['description']];
            } elseif ($state['clear'] && Cache::has($key) && $this->settle($key)) {
                $recovered[] = ['condition' => $condition, 'description' => $this->recoveredText($condition)];
            }
        }

        $failed = $this->newFailedJobs($system, $report['failed_jobs'] ?? null);

        if ($failed !== null) {
            $problems[] = ['condition' => self::FAILED_JOBS, 'description' => $failed];
        }

        return ['problems' => $problems, 'recovered' => $recovered];
    }

    /**
     * Whether each condition holds now, or has cleared (below the hysteresis line).
     *
     * @param  array<string, mixed>  $report
     * @return array<string, array{on: bool, clear: bool, description: string}|null>
     */
    private function states(array $report): array
    {
        $database = is_array($report['database'] ?? null) ? $report['database'] : [];
        $status = $database['status'] ?? null;
        $connections = is_numeric($database['connections_used_pct'] ?? null) ? (float) $database['connections_used_pct'] : null;
        $pending = is_numeric($report['pending_jobs'] ?? null) ? (int) $report['pending_jobs'] : null;

        return [
            self::DATABASE_DOWN => in_array($status, ['healthy', 'unhealthy'], true) ? [
                'on' => $status === 'unhealthy',
                'clear' => $status === 'healthy',
                'description' => 'the app cannot reach its database',
            ] : null,
            // An unreachable database reports no connections, which must not clear this.
            self::DATABASE_CONNECTIONS => $connections === null ? null : [
                'on' => $connections >= self::CONNECTIONS_ALERT_PCT,
                'clear' => $connections < self::CONNECTIONS_CLEAR_PCT,
                'description' => sprintf('%s%% of database connections in use', $this->number($connections)),
            ],
            self::QUEUE_BACKLOG => $pending === null ? null : [
                'on' => $pending >= self::BACKLOG_ALERT_JOBS,
                'clear' => $pending < self::BACKLOG_CLEAR_JOBS,
                'description' => sprintf('%s jobs waiting in the queue', number_format($pending)),
            ],
        ];
    }

    /**
     * New failed jobs since the last beacon, at most once per cooldown. The count
     * is the failed_jobs table's size, so a drop (someone retried or flushed them)
     * only moves the baseline.
     */
    private function newFailedJobs(MonitoredSystem $system, mixed $count): ?string
    {
        if (! is_numeric($count)) {
            return null;
        }

        $count = (int) $count;
        $countKey = $this->key($system, 'failed_count');
        $previous = Cache::get($countKey);
        Cache::put($countKey, $count, now()->addDays(self::FAILED_COUNT_TTL_DAYS));

        // The first report only sets the baseline: jobs that failed long ago are not news.
        if (! is_int($previous) || $count <= $previous) {
            return null;
        }

        $cooldown = $this->key($system, 'failed_cooldown');

        if (! Cache::add($cooldown, true, now()->addMinutes(self::FAILED_JOBS_COOLDOWN_MINUTES))) {
            return null;
        }

        $new = $count - $previous;

        return sprintf('%s new failed %s (%s in total)', number_format($new), $new === 1 ? 'job' : 'jobs', number_format($count));
    }

    /**
     * Takes a raised condition back once. Cache::forget answers true whether or not
     * the key was there (database store), so the pull runs under a lock instead.
     */
    private function settle(string $key): bool
    {
        return (bool) Cache::lock("{$key}:settle", self::SETTLE_LOCK_SECONDS)
            ->get(fn (): bool => Cache::pull($key) !== null);
    }

    private function recoveredText(string $condition): string
    {
        return match ($condition) {
            self::DATABASE_DOWN => 'the database is reachable again',
            self::DATABASE_CONNECTIONS => 'database connections are back to normal',
            default => 'the queue has caught up',
        };
    }

    private function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 1, '.', ''), '0'), '.');
    }

    private function key(MonitoredSystem $system, string $name): string
    {
        return "workload-alert:{$system->id}:{$name}";
    }
}
