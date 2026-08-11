<?php

namespace App\Services\MonitoredSystemServices;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class IncidentCountingService
{
    /**
     * Count Up→Down outages for multiple systems in a single query, broken down
     * by the source of the Down transition (HTTP probe vs BeaconX silence).
     *
     * @param  int[]  $systemIds
     * @return array<int, array{total: int, http: int, beacon: int}> [system_id => breakdown]
     */
    public function countOutagesForSystemsBulk(array $systemIds, Carbon $start, Carbon $end): array
    {
        if (empty($systemIds)) {
            return [];
        }

        $logs = DB::table('monitored_system_status_logs')
            ->whereIn('monitored_system_id', $systemIds)
            ->whereBetween('checked_at', [$start, $end])
            ->orderBy('monitored_system_id')
            ->orderBy('checked_at')
            ->get(['monitored_system_id', 'status', 'source']);

        $counts = array_fill_keys($systemIds, ['total' => 0, 'http' => 0, 'beacon' => 0]);
        $previousStatus = [];

        foreach ($logs as $log) {
            $id = $log->monitored_system_id;
            $prev = $previousStatus[$id] ?? null;

            if ($prev === 'Up' && $log->status === 'Down') {
                $counts[$id]['total']++;

                if ($log->source === 'http') {
                    $counts[$id]['http']++;
                } elseif ($log->source === 'beacon') {
                    $counts[$id]['beacon']++;
                }
            }

            $previousStatus[$id] = $log->status;
        }

        return $counts;
    }

    /**
     * Count BeaconX silence incidents for multiple systems in a single query.
     * Used to show "missed beacons" for beacon-only systems in place of uptime%.
     *
     * @param  int[]  $systemIds
     * @return array<int, int> [system_id => silence_incident_count]
     */
    public function countMissedBeaconsForSystemsBulk(array $systemIds, Carbon $start, Carbon $end): array
    {
        if (empty($systemIds)) {
            return [];
        }

        $counts = array_fill_keys($systemIds, 0);

        DB::table('monitored_system_beacon_errors')
            ->whereIn('monitored_system_id', $systemIds)
            ->where('type', 'silence')
            ->whereBetween('occurred_at', [$start, $end])
            ->selectRaw('monitored_system_id, COUNT(*) as cnt')
            ->groupBy('monitored_system_id')
            ->get()
            ->each(function ($row) use (&$counts) {
                $counts[$row->monitored_system_id] = (int) $row->cnt;
            });

        return $counts;
    }

    /**
     * Count Up→Down outages per day for a single system.
     *
     * @return array<string, int> ['M j' => outage_count]
     */
    public function countOutagesPerDayForSystem(int $systemId, Carbon $start, Carbon $end): array
    {
        $logs = DB::table('monitored_system_status_logs')
            ->where('monitored_system_id', $systemId)
            ->whereBetween('checked_at', [$start, $end])
            ->orderBy('checked_at')
            ->get(['checked_at', 'status']);

        $perDay = [];
        $previousStatus = null;

        foreach ($logs as $log) {
            $day = Carbon::parse($log->checked_at)->format('M j');

            if (! isset($perDay[$day])) {
                $perDay[$day] = 0;
            }

            if ($previousStatus === 'Up' && $log->status === 'Down') {
                $perDay[$day]++;
            }

            $previousStatus = $log->status;
        }

        return $perDay;
    }
}
