<?php

declare(strict_types=1);

namespace App\Services\MonitoredSystemServices;

use App\Models\HealthLog;
use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemHealthHour;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * A site's resource history for its Resources tab, from the health logs its
 * BeaconX agent already sends: CPU, RAM and disk, the job queue, database
 * latency and connections, response time, active sessions and network
 * traffic, plus the reboots the agent's uptime gives away and each metric's
 * peak. The last day is sampled from the health logs themselves; longer
 * windows read the hourly summaries of health:rollup-hours (averages per hour,
 * peaks the highest single report), falling back to sampled logs until a
 * system has any.
 */
class SiteResourceService
{
    /** The windows the tab offers, in days. */
    public const WINDOWS = [1, 7, 30];

    public const DEFAULT_WINDOW = 1;

    /** Points per chart; enough to see a shape, few enough to load quickly. */
    public const POINTS = 240;

    /** Windows longer than this many days read the hourly summaries. */
    private const RAW_MAX_DAYS = 1;

    /** Each peak metric and the hourly column that holds its highest report. */
    private const HOURLY_PEAK_COLUMNS = [
        'cpu' => 'cpu_max',
        'ram' => 'ram_max',
        'disk' => 'disk_max',
        'response_ms' => 'response_ms_max',
        'db_latency_ms' => 'db_latency_ms_max',
        'pending_jobs' => 'pending_jobs_max',
    ];

    /** The peaks shown beside the charts. */
    private const PEAK_METRICS = ['cpu', 'ram', 'disk', 'response_ms', 'db_latency_ms', 'pending_jobs'];

    /**
     * @return array{days: int, windows: list<int>, source: string, from: string, to: string, points: list<array<string, mixed>>, reboots: list<string>, uptime_seconds: ?int, reported_at: ?string, peaks: array<string, ?array{value: float|int, at: string}>}
     */
    public function forSystem(MonitoredSystem $system, CarbonInterface $now, int $days = self::DEFAULT_WINDOW): array
    {
        $days = in_array($days, self::WINDOWS, true) ? $days : self::DEFAULT_WINDOW;
        $from = $now->copy()->subDays($days);

        $window = [
            'days' => $days,
            'windows' => self::WINDOWS,
            'from' => $from->toIso8601String(),
            'to' => $now->toIso8601String(),
        ];

        $hours = $days > self::RAW_MAX_DAYS
            ? $system->healthHours()->where('hour_start', '>=', $from)->orderBy('hour_start')->get()
            : collect();

        if ($hours->isNotEmpty()) {
            $latest = $system->healthLogs()->latest('created_at')->latest('id')->first(['id', 'meta_data', 'created_at']);

            return $window + [
                'source' => 'hourly',
                'points' => $this->hourlyPoints($hours),
                'reboots' => $hours->pluck('last_reboot_at')->filter()
                    ->map(fn (CarbonInterface $at): string => $at->toIso8601String())->values()->all(),
                'uptime_seconds' => $latest === null ? null : $this->int($latest->meta_data['uptime'] ?? null),
                'reported_at' => $latest?->created_at?->toIso8601String(),
                'peaks' => $this->hourlyPeaks($hours),
            ];
        }

        $logs = $this->sampledLogs($system, $from);
        $points = $this->points($logs);
        $latest = $logs->last();

        return $window + [
            'source' => 'reports',
            'points' => $points,
            'reboots' => $this->reboots($logs),
            'uptime_seconds' => $latest === null ? null : $this->int($latest->meta_data['uptime'] ?? null),
            'reported_at' => $latest?->created_at?->toIso8601String(),
            'peaks' => $this->peaks($points),
        ];
    }

    /**
     * One point per summarised hour, in the same shape as the sampled reports:
     * averages where the hour has them, the highest report for counts, and
     * network traffic as the hour's average rate.
     *
     * @param  Collection<int, MonitoredSystemHealthHour>  $hours
     * @return list<array<string, mixed>>
     */
    private function hourlyPoints(Collection $hours): array
    {
        return $hours->map(function (MonitoredSystemHealthHour $hour): array {
            $seconds = $hour->network_seconds;

            return [
                'at' => $hour->hour_start->toIso8601String(),
                'cpu' => $this->float($hour->cpu_avg),
                'ram' => $this->float($hour->ram_avg),
                'disk' => $this->float($hour->disk_avg),
                'pending_jobs' => $hour->pending_jobs_max,
                'failed_jobs' => $hour->failed_jobs_max,
                'sessions' => $hour->sessions_max,
                'response_ms' => $this->float($hour->response_ms_avg),
                'db_latency_ms' => $this->float($hour->db_latency_ms_avg),
                'db_connections_pct' => $this->float($hour->db_connections_pct_max),
                'rx_bps' => $seconds ? round((int) $hour->rx_bytes / $seconds, 1) : null,
                'tx_bps' => $seconds ? round((int) $hour->tx_bytes / $seconds, 1) : null,
            ];
        })->values()->all();
    }

    /**
     * The highest single report of each metric, and the hour it fell in.
     *
     * @param  Collection<int, MonitoredSystemHealthHour>  $hours
     * @return array<string, ?array{value: float|int, at: string}>
     */
    private function hourlyPeaks(Collection $hours): array
    {
        $peaks = [];

        foreach (self::HOURLY_PEAK_COLUMNS as $metric => $column) {
            $peak = null;

            foreach ($hours as $hour) {
                $value = $hour->{$column};
                $value = $value === null ? null : (is_int($value) ? $value : (float) $value);

                if ($value !== null && ($peak === null || $value > $peak['value'])) {
                    $peak = ['value' => $value, 'at' => $hour->hour_start->toIso8601String()];
                }
            }

            $peaks[$metric] = $peak;
        }

        return $peaks;
    }

    /**
     * Evenly spread logs of the window, oldest first. Only ids are read for the
     * whole window; the chosen rows are then loaded with their metrics.
     *
     * @return Collection<int, HealthLog>
     */
    private function sampledLogs(MonitoredSystem $system, CarbonInterface $from): Collection
    {
        $ids = $system->healthLogs()
            ->where('created_at', '>=', $from)
            ->orderBy('created_at')
            ->orderBy('id')
            ->pluck('id');

        $count = $ids->count();

        if ($count > self::POINTS) {
            $step = ($count - 1) / (self::POINTS - 1);
            $ids = collect(range(0, self::POINTS - 1))->map(fn (int $i) => $ids[(int) round($i * $step)]);
        }

        return HealthLog::query()
            ->whereKey($ids->all())
            ->orderBy('created_at')
            ->orderBy('id')
            ->get(['id', 'monitored_system_id', 'cpu_usage', 'ram_usage', 'disk_usage', 'meta_data', 'created_at']);
    }

    /**
     * @param  Collection<int, HealthLog>  $logs
     * @return list<array<string, mixed>>
     */
    private function points(Collection $logs): array
    {
        $points = [];
        $previous = null;

        foreach ($logs as $log) {
            $meta = $log->meta_data ?? [];
            $database = is_array($meta['database'] ?? null) ? $meta['database'] : [];
            [$rx, $tx] = $this->networkRates($previous, $log);

            $points[] = [
                'at' => $log->created_at?->toIso8601String(),
                'cpu' => $this->float($log->cpu_usage),
                'ram' => $this->float($log->ram_usage),
                'disk' => $this->float($log->disk_usage),
                'pending_jobs' => $this->int($meta['pending_jobs'] ?? null),
                'failed_jobs' => $this->int($meta['failed_jobs'] ?? null),
                'sessions' => $this->int($meta['sessions'] ?? null),
                'response_ms' => $this->float($meta['avg_response_time'] ?? null),
                'db_latency_ms' => $this->float($database['latency_ms'] ?? null),
                'db_connections_pct' => $this->float($database['connections_used_pct'] ?? null),
                'rx_bps' => $rx,
                'tx_bps' => $tx,
            ];

            $previous = $log;
        }

        return $points;
    }

    /**
     * Bytes per second received and sent between two reports, from the agent's
     * byte counters since boot; null across a reboot or a missing counter.
     *
     * @return array{0: ?float, 1: ?float}
     */
    private function networkRates(?HealthLog $previous, HealthLog $current): array
    {
        if ($previous === null || $previous->created_at === null || $current->created_at === null) {
            return [null, null];
        }

        $seconds = $previous->created_at->diffInSeconds($current->created_at);
        $before = $previous->meta_data['network'] ?? null;
        $after = $current->meta_data['network'] ?? null;

        if ($seconds <= 0 || ! is_array($before) || ! is_array($after)) {
            return [null, null];
        }

        $rate = function (string $key) use ($before, $after, $seconds): ?float {
            $old = $this->int($before[$key] ?? null);
            $new = $this->int($after[$key] ?? null);

            return $old === null || $new === null || $new < $old ? null : round(($new - $old) / $seconds, 1);
        };

        return [$rate('rx'), $rate('tx')];
    }

    /**
     * When the host restarted: the agent's uptime is shorter than the time since
     * the previous report says it should be.
     *
     * @param  Collection<int, HealthLog>  $logs
     * @return list<string>
     */
    private function reboots(Collection $logs): array
    {
        $reboots = [];
        $previous = null;

        foreach ($logs as $log) {
            $uptime = $this->int($log->meta_data['uptime'] ?? null);
            $before = $previous === null ? null : $this->int($previous->meta_data['uptime'] ?? null);

            if ($uptime !== null && $before !== null && $log->created_at !== null && $previous->created_at !== null
                && $uptime < $before
                && $uptime < $previous->created_at->diffInSeconds($log->created_at)) {
                $reboots[] = $log->created_at->copy()->subSeconds($uptime)->toIso8601String();
            }

            $previous = $log;
        }

        return $reboots;
    }

    /**
     * @param  list<array<string, mixed>>  $points
     * @return array<string, ?array{value: float|int, at: string}>
     */
    private function peaks(array $points): array
    {
        $peaks = [];

        foreach (self::PEAK_METRICS as $metric) {
            $peak = null;

            foreach ($points as $point) {
                if ($point[$metric] !== null && ($peak === null || $point[$metric] > $peak['value'])) {
                    $peak = ['value' => $point[$metric], 'at' => (string) $point['at']];
                }
            }

            $peaks[$metric] = $peak;
        }

        return $peaks;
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
