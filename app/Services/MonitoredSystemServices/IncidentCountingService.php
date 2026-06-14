<?php

namespace App\Services\MonitoredSystemServices;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class IncidentCountingService
{
    /**
     * Count Up→Down outages for multiple systems in a single query.
     *
     * @param  int[]  $systemIds
     * @return array<int, int>  [system_id => outage_count]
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
            ->get(['monitored_system_id', 'status']);

        $counts = array_fill_keys($systemIds, 0);
        $previousStatus = [];

        foreach ($logs as $log) {
            $id = $log->monitored_system_id;
            $prev = $previousStatus[$id] ?? null;

            if ($prev === 'Up' && $log->status === 'Down') {
                $counts[$id]++;
            }

            $previousStatus[$id] = $log->status;
        }

        return $counts;
    }

    /**
     * Count Up→Down outages per day for a single system.
     *
     * @return array<string, int>  ['M j' => outage_count]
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

            if (!isset($perDay[$day])) {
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
