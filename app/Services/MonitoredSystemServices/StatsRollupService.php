<?php

declare(strict_types=1);

namespace App\Services\MonitoredSystemServices;

use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemBeaconError;
use App\Models\MonitoredSystemDailyStat;
use App\Models\MonitoredSystemStatusLog;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

/**
 * Keeps one MonitoredSystemDailyStat row per system per finished day, and
 * answers uptime questions over any range from those rows plus raw history for
 * the parts no row covers (today, partial edge days, days not yet rolled up).
 * Rows are derived data: rolling a day up again simply recomputes it.
 */
class StatsRollupService
{
    public function __construct(private readonly UptimeEngine $engine) {}

    /**
     * Recomputes and stores one finished day (app timezone) for the system.
     */
    public function rollupDay(MonitoredSystem $system, Carbon $date): MonitoredSystemDailyStat
    {
        $dayStart = $date->copy()->startOfDay();
        $dayEnd = $dayStart->copy()->addDay();

        if ($dayEnd->isAfter(now())) {
            throw new InvalidArgumentException("{$dayStart->toDateString()} has not finished yet.");
        }

        $measurement = $this->engine->measure($system, $dayStart, $dayEnd);

        $checks = MonitoredSystemStatusLog::where('monitored_system_id', $system->id)
            ->where('source', 'http')
            ->where('checked_at', '>=', $dayStart)
            ->where('checked_at', '<', $dayEnd);
        $upChecks = (clone $checks)->where('status', 'Up')->whereNotNull('response_time');

        $silences = MonitoredSystemBeaconError::where('monitored_system_id', $system->id)
            ->where('type', 'silence')
            ->where('occurred_at', '>=', $dayStart)
            ->where('occurred_at', '<', $dayEnd);

        $average = $upChecks->avg('response_time');

        return MonitoredSystemDailyStat::updateOrCreate(
            ['monitored_system_id' => $system->id, 'date' => $dayStart->toDateString()],
            [
                'observed_seconds' => $measurement->observedSeconds,
                'down_seconds' => $measurement->downSeconds,
                'http_down_seconds' => $measurement->httpDownSeconds,
                'beacon_down_seconds' => $measurement->beaconDownSeconds,
                'http_checks' => (clone $checks)->count(),
                'http_failed_checks' => (clone $checks)->where('status', 'Down')->count(),
                'beacons' => $system->healthLogs()->where('created_at', '>=', $dayStart)->where('created_at', '<', $dayEnd)->count(),
                'confirmed_silences' => (clone $silences)
                    ->where('consecutive_failures', '>=', MonitoredSystemBeaconError::CONFIRMED_AFTER_MISSES)
                    ->count(),
                'silences' => $silences->count(),
                'avg_response_time_ms' => $average === null ? null : round((float) $average, 2),
                'max_response_time_ms' => $upChecks->max('response_time'),
            ],
        );
    }

    /**
     * Uptime over [from, to): stored days where available, raw history for the rest.
     * Equal to measuring the whole range raw, because measurements add up.
     */
    public function measureRange(MonitoredSystem $system, Carbon $from, Carbon $to): UptimeMeasurement
    {
        $total = new UptimeMeasurement;
        $rawFrom = null;

        foreach ($this->segments($system, $from, $to) as [$start, $end, $stored]) {
            if ($stored === null) {
                $rawFrom ??= $start;

                continue;
            }

            // Contiguous raw stretches are measured in one pass.
            if ($rawFrom !== null) {
                $total = $total->plus($this->engine->measure($system, $rawFrom, $start));
                $rawFrom = null;
            }

            $total = $total->plus($stored->measurement());
        }

        if ($rawFrom !== null) {
            $total = $total->plus($this->engine->measure($system, $rawFrom, $to));
        }

        return $total;
    }

    /**
     * One measurement per calendar day touched by [from, to), keyed Y-m-d.
     *
     * @return array<string, UptimeMeasurement>
     */
    public function measureDays(MonitoredSystem $system, Carbon $from, Carbon $to): array
    {
        $days = [];

        foreach ($this->segments($system, $from, $to) as [$start, $end, $stored]) {
            $days[$start->toDateString()] = $stored?->measurement() ?? $this->engine->measure($system, $start, $end);
        }

        return $days;
    }

    /**
     * Splits [from, to) at day boundaries; each piece carries its stored row when
     * it is a whole finished day that has been rolled up.
     *
     * @return list<array{Carbon, Carbon, ?MonitoredSystemDailyStat}>
     */
    private function segments(MonitoredSystem $system, Carbon $from, Carbon $to): array
    {
        if (! $to->isAfter($from)) {
            return [];
        }

        $stored = MonitoredSystemDailyStat::where('monitored_system_id', $system->id)
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->get()
            ->keyBy(fn (MonitoredSystemDailyStat $row) => $row->date->toDateString());

        $today = now()->startOfDay();
        $segments = [];

        for ($start = $from->copy(); $start->lessThan($to); $start = $end) {
            $dayStart = $start->copy()->startOfDay();
            $end = $dayStart->copy()->addDay()->min($to);
            $wholeFinishedDay = $start->equalTo($dayStart) && $end->equalTo($dayStart->copy()->addDay()) && $dayStart->lessThan($today);

            $segments[] = [$start->copy(), $end->copy(), $wholeFinishedDay ? $stored->get($dayStart->toDateString()) : null];
        }

        return $segments;
    }
}
