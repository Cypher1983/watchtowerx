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
 * 9.1+). The beacon is not validated against this part of the payload, so an
 * agent sending something unexpected loses only the entries that are wrong,
 * never the whole report.
 */
class CronJobSyncService
{
    /** Bounds the writes one beacon can cause. */
    private const MAX_JOBS = 200;

    /** Mirrors BeaconX's StatusFile::isValidName(). */
    private const NAME_PATTERN = '/^[A-Za-z0-9_-][A-Za-z0-9._-]{0,99}$/';

    private const MAX_HOSTNAME_LENGTH = 255;

    private const MAX_SCHEDULE_LENGTH = 100;

    /**
     * Stores each reported job's latest run and returns the jobs this report
     * contained. Jobs missing from the report keep their last state.
     *
     * @return Collection<int, MonitoredSystemCronJob>
     */
    public function sync(MonitoredSystem $system, mixed $cron, CarbonInterface $reportedAt): Collection
    {
        $synced = collect();

        foreach ($this->entries($cron) as $entry) {
            $job = $system->cronJobs()->updateOrCreate(
                ['name' => $entry['name']],
                array_merge($entry, ['last_reported_at' => $reportedAt]),
            );

            $synced->push($job);
        }

        return $synced;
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

            $entries[$name] = [
                'name' => $name,
                'status' => in_array($job['status'] ?? null, MonitoredSystemCronJob::STATUSES, true) ? $job['status'] : null,
                'started_at' => $this->time($job['started_at'] ?? null),
                'finished_at' => $this->time($job['finished_at'] ?? null),
                'duration_ms' => $this->count($job['duration_ms'] ?? null),
                'exit_code' => is_int($job['exit_code'] ?? null) ? $job['exit_code'] : null,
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
