<?php

declare(strict_types=1);

namespace App\Services\MonitoredSystemServices;

use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemCronJob;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Records the cron jobs a BeaconX agent reports under `cron.jobs` (BeaconX
 * 9.1+), and their finished runs as history: each job's latest run, plus any
 * listed under `cron.runs` (every run since the last report). The beacon is
 * not validated against this part of the payload, so an agent sending
 * something unexpected loses only the entries that are wrong, never the whole
 * report.
 */
class CronJobSyncService
{
    /** Bounds the writes one beacon can cause. */
    private const MAX_JOBS = 200;

    /** Runs taken from one report's `cron.runs`; the oldest beyond this are left out. */
    private const MAX_RUNS = 500;

    /** The fields of a job's latest run that make it a run. */
    private const RUN_FIELDS = ['name', 'status', 'started_at', 'finished_at', 'duration_ms', 'exit_code'];

    /** Mirrors BeaconX's StatusFile::isValidName(). */
    private const NAME_PATTERN = '/^[A-Za-z0-9_-][A-Za-z0-9._-]{0,99}$/';

    private const MAX_HOSTNAME_LENGTH = 255;

    private const MAX_SCHEDULE_LENGTH = 100;

    public function __construct(private readonly CronJobRunRecorder $runs) {}

    /**
     * Stores each reported job's latest run and returns the jobs this report
     * contained, and records their finished runs. Jobs missing from the report
     * keep their last state.
     *
     * @return Collection<int, MonitoredSystemCronJob>
     */
    public function sync(MonitoredSystem $system, mixed $cron, CarbonInterface $reportedAt): Collection
    {
        $synced = collect();
        $entries = $this->entries($cron);

        foreach ($entries as $entry) {
            $job = $system->cronJobs()->updateOrCreate(
                ['name' => $entry['name']],
                array_merge($entry, ['last_reported_at' => $reportedAt]),
            );

            $synced->push($job);
        }

        $this->runs->record($system, $synced, array_merge($this->listedRuns($cron), array_map(
            fn (array $entry): array => array_intersect_key($entry, array_flip(self::RUN_FIELDS)),
            $entries,
        )));

        return $synced;
    }

    /**
     * Runs listed under `cron.runs`, newest MAX_RUNS kept, each with the same
     * checks as a job's latest run.
     *
     * @return list<array{name: string, status: ?string, started_at: ?Carbon, finished_at: ?Carbon, duration_ms: ?int, exit_code: ?int}>
     */
    private function listedRuns(mixed $cron): array
    {
        $runs = is_array($cron) ? ($cron['runs'] ?? null) : null;

        if (! is_array($runs) || ! array_is_list($runs)) {
            return [];
        }

        $listed = [];

        foreach (array_slice($runs, -self::MAX_RUNS) as $run) {
            $name = is_array($run) ? ($run['name'] ?? null) : null;

            if (! is_string($name) || ! preg_match(self::NAME_PATTERN, $name)) {
                continue;
            }

            $listed[] = $this->run($name, $run);
        }

        return $listed;
    }

    /**
     * @param  array<mixed>  $run
     * @return array{name: string, status: ?string, started_at: ?Carbon, finished_at: ?Carbon, duration_ms: ?int, exit_code: ?int}
     */
    private function run(string $name, array $run): array
    {
        return [
            'name' => $name,
            'status' => in_array($run['status'] ?? null, MonitoredSystemCronJob::STATUSES, true) ? $run['status'] : null,
            'started_at' => $this->time($run['started_at'] ?? null),
            'finished_at' => $this->time($run['finished_at'] ?? null),
            'duration_ms' => $this->count($run['duration_ms'] ?? null),
            'exit_code' => is_int($run['exit_code'] ?? null) ? $run['exit_code'] : null,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function entries(mixed $cron): array
    {
        $jobs = is_array($cron) ? ($cron['jobs'] ?? null) : null;

        if (! is_array($jobs) || ! array_is_list($jobs)) {
            return [];
        }

        $entries = [];

        foreach (array_slice($jobs, 0, self::MAX_JOBS) as $job) {
            $name = is_array($job) ? ($job['name'] ?? null) : null;

            if (! is_string($name) || ! preg_match(self::NAME_PATTERN, $name) || isset($entries[$name])) {
                continue;
            }

            $entries[$name] = $this->run($name, $job) + [
                'last_success_at' => $this->time($job['last_success_at'] ?? null),
                'hostname' => $this->text($job['hostname'] ?? null, self::MAX_HOSTNAME_LENGTH),
                'schedule' => $this->text($job['schedule'] ?? null, self::MAX_SCHEDULE_LENGTH),
                'overdue' => is_bool($job['overdue'] ?? null) ? $job['overdue'] : null,
            ];
        }

        return array_values($entries);
    }

    /**
     * BeaconX sends UTC (2026-12-09T02:00:00Z); Eloquent stores the wall-clock
     * time without converting, so it is converted to the app timezone first.
     */
    private function time(mixed $value): ?Carbon
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return Carbon::parse($value)->setTimezone(config('app.timezone'));
        } catch (Throwable) {
            return null;
        }
    }

    private function count(mixed $value): ?int
    {
        return is_int($value) && $value >= 0 ? $value : null;
    }

    private function text(mixed $value, int $maxLength): ?string
    {
        return is_string($value) && $value !== '' ? mb_substr($value, 0, $maxLength) : null;
    }
}
