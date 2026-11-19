<?php

declare(strict_types=1);

namespace App\Services\MonitoredSystemServices;

use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemBeaconError;
use App\Models\MonitoredSystemStatusLog;
use Carbon\Carbon;

/**
 * The one definition of uptime, matching the combined status: a system is down
 * while its HTTP checks fail or its beacon is confirmed silent.
 *
 * Observed time is when either signal tells us the state: from each HTTP check
 * until the next one (at most HTTP_STATE_VALID_FOR_MINUTES, so a stopped monitor
 * means "unknown", not "down forever"), and from the agent's first beacon on.
 * Unobserved time counts neither as up nor as down.
 */
class UptimeEngine
{
    /** HTTP checks run every few minutes; a state older than this is no longer known. */
    public const HTTP_STATE_VALID_FOR_MINUTES = 60;

    private const SECONDS_PER_MINUTE = 60;

    /** @var array<int, int> First beacon time per system; never changes once set. */
    private array $firstBeaconAt = [];

    public function measure(MonitoredSystem $system, Carbon $from, Carbon $to): UptimeMeasurement
    {
        $start = $from->getTimestamp();
        $end = $to->getTimestamp();

        if ($end <= $start) {
            return new UptimeMeasurement;
        }

        [$httpObserved, $httpDown] = $this->httpIntervals($system, $from, $to);
        [$beaconObserved, $beaconDown] = $this->beaconIntervals($system, $from, $to);

        return new UptimeMeasurement(
            observedSeconds: $this->coveredSeconds([...$httpObserved, ...$beaconObserved], $start, $end),
            downSeconds: $this->coveredSeconds([...$httpDown, ...$beaconDown], $start, $end),
            httpDownSeconds: $this->coveredSeconds($httpDown, $start, $end),
            beaconDownSeconds: $this->coveredSeconds($beaconDown, $start, $end),
        );
    }

    /**
     * Each HTTP check states the system's HTTP health until the next check, for
     * at most HTTP_STATE_VALID_FOR_MINUTES. The last check before the window
     * carries its state into it.
     *
     * @return array{0: list<array{int, int}>, 1: list<array{int, int}>} [observed, down]
     */
    private function httpIntervals(MonitoredSystem $system, Carbon $from, Carbon $to): array
    {
        $validFor = self::HTTP_STATE_VALID_FOR_MINUTES * self::SECONDS_PER_MINUTE;

        $checks = MonitoredSystemStatusLog::where('monitored_system_id', $system->id)
            ->where('source', 'http')
            ->where('checked_at', '>=', $from->copy()->subSeconds($validFor))
            ->where('checked_at', '<', $to)
            ->orderBy('checked_at')
            ->get(['status', 'checked_at'])
            ->map(fn (MonitoredSystemStatusLog $check) => [$check->checked_at->getTimestamp(), $check->status === 'Down'])
            ->all();

        // Only the last check before the window matters; earlier ones are superseded.
        $firstInWindow = 0;
        foreach ($checks as $i => [$at]) {
            if ($at < $from->getTimestamp()) {
                $firstInWindow = $i;
            }
        }
        $checks = array_slice($checks, $firstInWindow);

        $observed = [];
        $down = [];
        foreach ($checks as $i => [$at, $isDown]) {
            $until = min($checks[$i + 1][0] ?? PHP_INT_MAX, $at + $validFor);
            $observed[] = [$at, $until];
            if ($isDown) {
                $down[] = [$at, $until];
            }
        }

        return [$observed, $down];
    }

    /**
     * The beacon is observed from the agent's first report on; it is down during
     * confirmed silences only (a single late beacon never marked the system Down).
     *
     * @return array{0: list<array{int, int}>, 1: list<array{int, int}>} [observed, down]
     */
    private function beaconIntervals(MonitoredSystem $system, Carbon $from, Carbon $to): array
    {
        $firstBeaconAt = $this->firstBeaconAt($system);

        if ($firstBeaconAt === null || $firstBeaconAt >= $to->getTimestamp()) {
            return [[], []];
        }

        $silences = MonitoredSystemBeaconError::where('monitored_system_id', $system->id)
            ->where('type', 'silence')
            ->where('consecutive_failures', '>=', MonitoredSystemBeaconError::CONFIRMED_AFTER_MISSES)
            ->where('occurred_at', '<', $to)
            ->where(fn ($query) => $query->whereNull('resolved_at')->orWhere('resolved_at', '>', $from))
            ->get(['occurred_at', 'resolved_at'])
            ->map(fn (MonitoredSystemBeaconError $silence) => [
                $silence->occurred_at->getTimestamp(),
                $silence->resolved_at?->getTimestamp() ?? PHP_INT_MAX,
            ])
            ->all();

        return [[[$firstBeaconAt, PHP_INT_MAX]], $silences];
    }

    private function firstBeaconAt(MonitoredSystem $system): ?int
    {
        if (! isset($this->firstBeaconAt[$system->id])) {
            // MIN over the (monitored_system_id, created_at) index is a single index
            // lookup; ORDER BY id LIMIT 1 can make MySQL walk the primary key instead.
            $first = $system->healthLogs()->min('created_at');

            if ($first === null) {
                return null;
            }

            $this->firstBeaconAt[$system->id] = Carbon::parse($first)->getTimestamp();
        }

        return $this->firstBeaconAt[$system->id];
    }

    /**
     * Total length of the union of the intervals, clipped to [start, end).
     *
     * @param  list<array{int, int}>  $intervals
     */
    private function coveredSeconds(array $intervals, int $start, int $end): int
    {
        $clipped = [];
        foreach ($intervals as [$from, $to]) {
            $from = max($from, $start);
            $to = min($to, $end);
            if ($to > $from) {
                $clipped[] = [$from, $to];
            }
        }

        usort($clipped, fn (array $a, array $b) => $a[0] <=> $b[0]);

        $total = 0;
        $cursor = $start;
        foreach ($clipped as [$from, $to]) {
            $from = max($from, $cursor);
            if ($to > $from) {
                $total += $to - $from;
                $cursor = $to;
            }
        }

        return $total;
    }
}
