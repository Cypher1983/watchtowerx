<?php

declare(strict_types=1);

namespace App\Services\MonitoredSystemServices;

use App\Models\MonitoredSystemBeaconError;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class IncidentCountingService
{
    /**
     * Count outages for multiple systems, broken down by source: HTTP outages are
     * Up→Down transitions in the status logs, beacon outages are confirmed silences
     * that started in the window (the same events uptime counts as downtime).
     * Status logs from beacons (written before silences were tracked) are skipped,
     * so a beacon outage is never counted twice.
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
            ->where(fn ($query) => $query->whereNull('source')->orWhere('source', '!=', 'beacon'))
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
                }
            }

            $previousStatus[$id] = $log->status;
        }

        foreach ($this->confirmedSilenceStarts($systemIds, $start, $end) as $silence) {
            $counts[$silence->monitored_system_id]['total']++;
            $counts[$silence->monitored_system_id]['beacon']++;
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
     * Count outages per day for a single system: HTTP Up→Down transitions plus
     * confirmed beacon silences, as in countOutagesForSystemsBulk().
     *
     * @return array<string, int> ['M j' => outage_count]
     */
    public function countOutagesPerDayForSystem(int $systemId, Carbon $start, Carbon $end): array
    {
        $logs = DB::table('monitored_system_status_logs')
            ->where('monitored_system_id', $systemId)
            ->whereBetween('checked_at', [$start, $end])
            ->where(fn ($query) => $query->whereNull('source')->orWhere('source', '!=', 'beacon'))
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

        foreach ($this->confirmedSilenceStarts([$systemId], $start, $end) as $silence) {
            $day = $silence->occurred_at->format('M j');
            $perDay[$day] = ($perDay[$day] ?? 0) + 1;
        }

        return $perDay;
    }

    /**
     * @param  int[]  $systemIds
     * @return Collection<int, MonitoredSystemBeaconError>
     */
    private function confirmedSilenceStarts(array $systemIds, Carbon $start, Carbon $end): Collection
    {
        return MonitoredSystemBeaconError::confirmedSilences()
            ->whereIn('monitored_system_id', $systemIds)
            ->whereBetween('occurred_at', [$start, $end])
            ->get(['monitored_system_id', 'occurred_at']);
    }
}
