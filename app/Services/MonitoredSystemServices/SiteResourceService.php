<?php

declare(strict_types=1);

namespace App\Services\MonitoredSystemServices;

use App\Models\HealthLog;
use App\Models\MonitoredSystem;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * A site's resource history for its Resources tab, from the health logs its
 * BeaconX agent already sends: CPU, RAM and disk, the job queue, database
 * latency and connections, response time, active sessions and network
 * traffic, evenly sampled over the chosen window, plus the reboots the
 * agent's uptime gives away and each metric's peak.
 */
class SiteResourceService
{
    /** The windows the tab offers, in days. */
    public const WINDOWS = [1, 7];

    public const DEFAULT_WINDOW = 1;

    /** Points per chart; enough to see a shape, few enough to load quickly. */
    public const POINTS = 240;

    /** The peaks shown beside the charts. */
    private const PEAK_METRICS = ['cpu', 'ram', 'disk', 'response_ms', 'db_latency_ms', 'pending_jobs'];

    /**
     * @return array{days: int, windows: list<int>, from: string, to: string, points: list<array<string, mixed>>, reboots: list<string>, uptime_seconds: ?int, reported_at: ?string, peaks: array<string, ?array{value: float|int, at: string}>}
     */
    public function forSystem(MonitoredSystem $system, CarbonInterface $now, int $days = self::DEFAULT_WINDOW): array
    {
        $days = in_array($days, self::WINDOWS, true) ? $days : self::DEFAULT_WINDOW;
        $from = $now->copy()->subDays($days);

        $logs = $this->sampledLogs($system, $from);
        $points = $this->points($logs);
        $latest = $logs->last();

        return [
            'days' => $days,
            'windows' => self::WINDOWS,
            'from' => $from->toIso8601String(),
            'to' => $now->toIso8601String(),
            'points' => $points,
            'reboots' => $this->reboots($logs),
            'uptime_seconds' => $latest === null ? null : $this->int($latest->meta_data['uptime'] ?? null),
            'reported_at' => $latest?->created_at?->toIso8601String(),
            'peaks' => $this->peaks($points),
        ];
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
