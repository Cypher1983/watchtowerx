<?php

declare(strict_types=1);

namespace App\Services\MonitoredSystemServices;

use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemBeaconError;
use App\Models\MonitoredSystemStatusLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Computes a system's 30-day uptime percentage from two independent signals:
 * HTTP-derived Up/Down transitions in monitored_system_status_logs, and
 * BeaconX silence windows in monitored_system_beacon_errors. Down periods
 * from both sources are merged (as a union) so overlapping outages are not
 * double-counted.
 *
 * Beacon-only systems (no HTTP/cron check) derive uptime from confirmed
 * silences alone, measured from the agent's first report.
 */
class UptimeCalculatorService
{
    private const UPTIME_BASELINE_MIN_CHECKS = 12;

    private const UPTIME_BASELINE_MIN_SECONDS = 86400;

    public function calculate(MonitoredSystem $system): ?float
    {
        $windowStart = now()->subDays(30);
        $windowEnd = now();

        if ($system->is_beacon_only) {
            // Downtime comes only from confirmed silences, measured from the agent's first
            // report so time before monitoring started is not counted as "up".
            $firstBeaconAt = $system->healthLogs()->min('created_at');

            if ($firstBeaconAt === null) {
                return null; // agent has never reported
            }

            $windowStart = $windowStart->max(Carbon::parse($firstBeaconAt));

            if ($windowStart->diffInSeconds($windowEnd) < self::UPTIME_BASELINE_MIN_SECONDS) {
                return null;
            }

            $downIntervals = [];
        } else {
            $httpLogs = MonitoredSystemStatusLog::where('monitored_system_id', $system->id)
                ->where('checked_at', '>=', $windowStart)
                ->where('source', 'http')
                ->orderBy('checked_at')
                ->get(['status', 'checked_at']);

            $hasHttpBaseline = $httpLogs->count() >= self::UPTIME_BASELINE_MIN_CHECKS
                && $httpLogs->first()->checked_at->diffInSeconds($httpLogs->last()->checked_at) >= self::UPTIME_BASELINE_MIN_SECONDS;

            $hasBeaconBaseline = $system->healthLogs()->where('created_at', '>=', $windowStart)->exists();

            if (! $hasHttpBaseline && ! $hasBeaconBaseline) {
                return null;
            }

            $downIntervals = $hasHttpBaseline
                ? $this->downIntervalsFromStatusLogs($httpLogs, $windowStart, $windowEnd)
                : [];
        }

        // Only confirmed silences are downtime; a single late beacon never marked the
        // system Down, so counting it would show downtime that never happened.
        $silences = MonitoredSystemBeaconError::where('monitored_system_id', $system->id)
            ->where('type', 'silence')
            ->where('consecutive_failures', '>=', MonitoredSystemBeaconError::CONFIRMED_AFTER_MISSES)
            ->where(function ($query) use ($windowStart) {
                $query->whereNull('resolved_at')->orWhere('resolved_at', '>=', $windowStart);
            })
            ->get(['occurred_at', 'resolved_at']);

        foreach ($silences as $silence) {
            $downIntervals[] = [
                $silence->occurred_at->isAfter($windowStart) ? $silence->occurred_at : $windowStart,
                $silence->resolved_at ?? $windowEnd,
            ];
        }

        $totalSeconds = $windowStart->diffInSeconds($windowEnd);
        $downSeconds = min($this->mergedDownSeconds($downIntervals, $windowStart, $windowEnd), $totalSeconds);

        return round((1 - $downSeconds / $totalSeconds) * 100, 2);
    }

    /**
     * @param  Collection<int, MonitoredSystemStatusLog>  $logs
     * @return array<int, array{0: Carbon, 1: Carbon}>
     */
    private function downIntervalsFromStatusLogs(Collection $logs, Carbon $windowStart, Carbon $windowEnd): array
    {
        $intervals = [];
        $first = $logs->first();

        if ($first->checked_at->isAfter($windowStart) && $first->status === 'Down') {
            $intervals[] = [$windowStart, $first->checked_at];
        }

        for ($i = 0; $i < $logs->count() - 1; $i++) {
            $current = $logs[$i];
            $next = $logs[$i + 1];
            if ($current->status === 'Down') {
                $intervals[] = [$current->checked_at, $next->checked_at];
            }
        }

        $last = $logs->last();
        if ($last->status === 'Down') {
            $intervals[] = [$last->checked_at, $windowEnd];
        }

        return $intervals;
    }

    /**
     * @param  array<int, array{0: Carbon, 1: Carbon}>  $intervals
     */
    private function mergedDownSeconds(array $intervals, Carbon $windowStart, Carbon $windowEnd): int
    {
        if (empty($intervals)) {
            return 0;
        }

        $clipped = [];
        foreach ($intervals as [$start, $end]) {
            $start = $start->isBefore($windowStart) ? $windowStart : $start;
            $end = $end->isAfter($windowEnd) ? $windowEnd : $end;
            if ($end->isAfter($start)) {
                $clipped[] = [$start, $end];
            }
        }

        usort($clipped, fn (array $a, array $b) => $a[0]->timestamp <=> $b[0]->timestamp);

        $merged = [];
        foreach ($clipped as $interval) {
            if (empty($merged)) {
                $merged[] = $interval;

                continue;
            }

            $lastIndex = count($merged) - 1;
            if ($interval[0]->lessThanOrEqualTo($merged[$lastIndex][1])) {
                if ($interval[1]->isAfter($merged[$lastIndex][1])) {
                    $merged[$lastIndex][1] = $interval[1];
                }
            } else {
                $merged[] = $interval;
            }
        }

        return (int) array_sum(array_map(
            fn (array $interval) => $interval[0]->diffInSeconds($interval[1]),
            $merged
        ));
    }
}
