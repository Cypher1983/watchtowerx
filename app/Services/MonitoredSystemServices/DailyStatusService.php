<?php

declare(strict_types=1);

namespace App\Services\MonitoredSystemServices;

use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemDailyStat;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * One status per site per day for the Overview's daily status strips.
 *
 * Finished days come from the rolled-up daily stats in a single query; today is
 * not rolled up yet, so it is measured live. Past days without a stored row show
 * as "no data" rather than being re-measured from raw history.
 */
class DailyStatusService
{
    /** A day with at least this much downtime counts as down, not partial. */
    public const DOWN_DAY_SECONDS = 3600;

    public const STATE_UP = 'up';

    public const STATE_PARTIAL = 'partial';

    public const STATE_DOWN = 'down';

    public const STATE_NONE = 'none';

    public function __construct(private readonly UptimeEngine $engine) {}

    /**
     * @param  Collection<int, MonitoredSystem>  $systems
     * @return array<int, list<array{date: string, state: string, uptime: ?float}>> keyed by system id
     */
    public function forSystems(Collection $systems, Carbon $start, Carbon $end): array
    {
        $firstDay = $start->copy()->startOfDay();
        $lastDay = $end->copy()->startOfDay();
        $today = now()->startOfDay();

        if ($systems->isEmpty() || $lastDay->lessThan($firstDay)) {
            return [];
        }

        $stored = MonitoredSystemDailyStat::whereIn('monitored_system_id', $systems->pluck('id')->all())
            ->whereBetween('date', [$firstDay->toDateString(), $lastDay->toDateString()])
            ->get(['monitored_system_id', 'date', 'observed_seconds', 'down_seconds', 'http_down_seconds', 'beacon_down_seconds'])
            ->groupBy('monitored_system_id')
            ->map(fn (Collection $rows) => $rows->keyBy(fn (MonitoredSystemDailyStat $row) => $row->date->toDateString()));

        $result = [];

        foreach ($systems as $system) {
            $rows = $stored->get($system->id, collect());
            $days = [];

            for ($day = $firstDay->copy(); $day->lessThanOrEqualTo($lastDay); $day->addDay()) {
                $date = $day->toDateString();

                $measurement = match (true) {
                    $day->equalTo($today) => $this->engine->measure($system, $today, now()),
                    $day->greaterThan($today) => null,
                    default => $rows->get($date)?->measurement(),
                };

                $days[] = [
                    'date' => $date,
                    'state' => $this->classify($measurement),
                    'uptime' => $measurement?->uptimePercent(),
                ];
            }

            $result[$system->id] = $days;
        }

        return $result;
    }

    /**
     * Up all day, a short outage, down for an hour or more, or nothing measured.
     */
    public function classify(?UptimeMeasurement $measurement): string
    {
        return match (true) {
            $measurement === null || $measurement->observedSeconds === 0 => self::STATE_NONE,
            $measurement->downSeconds >= self::DOWN_DAY_SECONDS => self::STATE_DOWN,
            $measurement->downSeconds > 0 => self::STATE_PARTIAL,
            default => self::STATE_UP,
        };
    }
}
