<?php

declare(strict_types=1);

namespace App\Services\MonitoredSystemServices;

use App\Models\HealthLog;
use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemHealthHour;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Summarises a system's BeaconX reports per finished hour (app timezone) into
 * monitored_system_health_hours, for the site page's longer views. Rows are
 * derived: rolling an hour up again recomputes it from the health logs.
 */
class HealthHourRollupService
{
    /** How far back a system's hours are filled when it has none yet. */
    public const BACKFILL_DAYS = 30;

    /** Hours rolled up per system per run, so the first run after a deploy stays short. */
    public const MAX_HOURS_PER_RUN = 168;

    private const SECONDS_PER_HOUR = 3600;

    private const LOG_COLUMNS = ['id', 'monitored_system_id', 'cpu_usage', 'ram_usage', 'disk_usage', 'meta_data', 'created_at'];

    /**
     * Rolls up the system's finished hours with reports that have no row yet,
     * oldest first, at most MAX_HOURS_PER_RUN. Hours without reports are skipped.
     *
     * @return int The hours rolled up
     */
    public function rollupPending(MonitoredSystem $system, CarbonInterface $now): int
    {
        $until = $now->copy()->startOfHour();
        $latest = $system->healthHours()->max('hour_start');
        $from = $latest === null
            ? $until->copy()->subDays(self::BACKFILL_DAYS)
            : Carbon::parse((string) $latest)->addHour();

        $rolled = 0;

        while ($rolled < self::MAX_HOURS_PER_RUN) {
            $next = $system->healthLogs()
                ->where('created_at', '>=', $from)
                ->where('created_at', '<', $until)
                ->min('created_at');

            if ($next === null) {
                break;
            }

            $hour = Carbon::parse((string) $next)->startOfHour();
            $this->rollupHour($system, $hour);
            $rolled++;
            $from = $hour->copy()->addHour();
        }

        return $rolled;
    }

    /**
     * Recomputes and stores one finished hour; null when it had no reports.
     */
    public function rollupHour(MonitoredSystem $system, CarbonInterface $hour): ?MonitoredSystemHealthHour
    {
        $start = $hour->copy()->startOfHour();
        $end = $start->copy()->addHour();

        if ($end->isAfter(now())) {
            throw new InvalidArgumentException("{$start->toDateTimeString()} has not finished yet.");
        }

        $logs = $system->healthLogs()
            ->where('created_at', '>=', $start)
            ->where('created_at', '<', $end)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get(self::LOG_COLUMNS);

        if ($logs->isEmpty()) {
            return null;
        }

        // The report before the hour, so the first pair's traffic and restart count too.
        $before = $system->healthLogs()
            ->where('created_at', '<', $start)
            ->where('created_at', '>=', $start->copy()->subHour())
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->first(self::LOG_COLUMNS);

        $series = fn (callable $value): Collection => $logs->map($value)->filter(fn ($v) => $v !== null)->values();
        $meta = fn (HealthLog $log, string $key): mixed => $log->meta_data[$key] ?? null;
        $database = fn (HealthLog $log, string $key): mixed => is_array($log->meta_data['database'] ?? null) ? ($log->meta_data['database'][$key] ?? null) : null;

        $cpu = $series(fn (HealthLog $log) => $this->float($log->cpu_usage));
        $ram = $series(fn (HealthLog $log) => $this->float($log->ram_usage));
        $disk = $series(fn (HealthLog $log) => $this->float($log->disk_usage));
        $response = $series(fn (HealthLog $log) => $this->float($meta($log, 'avg_response_time')));
        $latency = $series(fn (HealthLog $log) => $this->float($database($log, 'latency_ms')));
        $connections = $series(fn (HealthLog $log) => $this->float($database($log, 'connections_used_pct')));
        $pending = $series(fn (HealthLog $log) => $this->int($meta($log, 'pending_jobs')));
        $failed = $series(fn (HealthLog $log) => $this->int($meta($log, 'failed_jobs')));
        $sessions = $series(fn (HealthLog $log) => $this->int($meta($log, 'sessions')));

        $pairs = $this->pairs($before, $logs);
        $network = $this->network($pairs);
        $reboots = $this->reboots($pairs);

        return MonitoredSystemHealthHour::updateOrCreate(
            ['monitored_system_id' => $system->id, 'hour_start' => $start->toDateTimeString()],
            [
                'reports' => $logs->count(),
                'cpu_avg' => $this->avg($cpu),
                'cpu_max' => $cpu->max(),
                'ram_avg' => $this->avg($ram),
                'ram_max' => $ram->max(),
                'disk_avg' => $this->avg($disk),
                'disk_max' => $disk->max(),
                'pending_jobs_max' => $pending->max(),
                'failed_jobs_max' => $failed->max(),
                'sessions_max' => $sessions->max(),
                'response_ms_avg' => $this->avg($response),
                'response_ms_max' => $response->max(),
                'db_latency_ms_avg' => $this->avg($latency),
                'db_latency_ms_max' => $latency->max(),
                'db_connections_pct_max' => $connections->max(),
                'rx_bytes' => $network['rx'],
                'tx_bytes' => $network['tx'],
                'network_seconds' => $network['seconds'],
                'reboots' => count($reboots),
                'last_reboot_at' => $reboots === [] ? null : end($reboots)->toDateTimeString(),
            ],
        );
    }

    /**
     * Consecutive reports, the first starting from the report before the hour.
     *
     * @param  Collection<int, HealthLog>  $logs
     * @return list<array{0: HealthLog, 1: HealthLog}>
     */
    private function pairs(?HealthLog $before, Collection $logs): array
    {
        $pairs = [];
        $previous = $before;

        foreach ($logs as $log) {
            if ($previous !== null) {
                $pairs[] = [$previous, $log];
            }

            $previous = $log;
        }

        return $pairs;
    }

    /**
     * Bytes received and sent between reports, from the agent's counters since
     * boot. A pair whose counters went down (a restart) or are missing is left
     * out, and so are its seconds, so bytes over seconds stays a true rate.
     *
     * @param  list<array{0: HealthLog, 1: HealthLog}>  $pairs
     * @return array{rx: ?int, tx: ?int, seconds: ?int}
     */
    private function network(array $pairs): array
    {
        $rx = 0;
        $tx = 0;
        $seconds = 0;

        foreach ($pairs as [$previous, $current]) {
            $old = $previous->meta_data['network'] ?? null;
            $new = $current->meta_data['network'] ?? null;
            $span = (int) $previous->created_at?->diffInSeconds($current->created_at);

            if (! is_array($old) || ! is_array($new) || $span <= 0 || $span > self::SECONDS_PER_HOUR) {
                continue;
            }

            [$oldRx, $newRx, $oldTx, $newTx] = [$this->int($old['rx'] ?? null), $this->int($new['rx'] ?? null), $this->int($old['tx'] ?? null), $this->int($new['tx'] ?? null)];

            if ($oldRx === null || $newRx === null || $oldTx === null || $newTx === null || $newRx < $oldRx || $newTx < $oldTx) {
                continue;
            }

            $rx += $newRx - $oldRx;
            $tx += $newTx - $oldTx;
            $seconds += $span;
        }

        return $seconds === 0
            ? ['rx' => null, 'tx' => null, 'seconds' => null]
            : ['rx' => $rx, 'tx' => $tx, 'seconds' => $seconds];
    }

    /**
     * When the host restarted: its uptime is shorter than the time since the
     * previous report says it should be.
     *
     * @param  list<array{0: HealthLog, 1: HealthLog}>  $pairs
     * @return list<CarbonInterface>
     */
    private function reboots(array $pairs): array
    {
        $reboots = [];

        foreach ($pairs as [$previous, $current]) {
            $before = $this->int($previous->meta_data['uptime'] ?? null);
            $uptime = $this->int($current->meta_data['uptime'] ?? null);

            if ($uptime !== null && $before !== null && $previous->created_at !== null && $current->created_at !== null
                && $uptime < $before
                && $uptime < $previous->created_at->diffInSeconds($current->created_at)) {
                $reboots[] = $current->created_at->copy()->subSeconds($uptime);
            }
        }

        return $reboots;
    }

    /** @param  Collection<int, float>  $values */
    private function avg(Collection $values): ?float
    {
        return $values->isEmpty() ? null : round((float) $values->avg(), 2);
    }

    private function float(mixed $value): ?float
    {
        return is_numeric($value) ? round((float) $value, 2) : null;
    }

    private function int(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }
}
