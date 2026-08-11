<?php

namespace App\Services\MonitoredSystemServices;

use App\Models\MonitoredSystem;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class DashboardAnalyticsService
{
    private const UPTIME_BASELINE_MIN_CHECKS = 12;

    public function __construct(private readonly IncidentCountingService $incidentCounting) {}

    public function getErrorsPerIspChartData(Carbon $startDate, Carbon $endDate): array
    {
        $cacheKey = 'dashboard_isp_errors_'.$startDate->format('Y-m-d').'_'.$endDate->format('Y-m-d');

        return cache()->remember($cacheKey, 300, function () use ($startDate, $endDate) {
            $systems = MonitoredSystem::where('is_active', true)
                ->with('isp')
                ->whereHas('isp', function ($query) {
                    $query->where('is_active', true);
                })
                ->get();

            $systemsByIsp = $systems->groupBy('isp.code');
            $allSystemIds = $systems->pluck('id')->all();
            $outagesBySystem = $this->incidentCounting->countOutagesForSystemsBulk($allSystemIds, $startDate, $endDate);

            $ispIncidents = [];
            foreach ($systemsByIsp as $ispCode => $ispSystems) {
                $totalIncidents = $ispSystems->sum(fn ($s) => $outagesBySystem[$s->id]['total'] ?? 0);
                $ispIncidents[] = [
                    'isp_code' => $ispCode,
                    'isp_name' => $ispSystems->first()->isp->name,
                    'incident_count' => $totalIncidents,
                ];
            }

            usort($ispIncidents, fn ($a, $b) => $b['incident_count'] <=> $a['incident_count']);

            $labels = [];
            $data = [];
            foreach ($ispIncidents as $ispError) {
                $labels[] = $ispError['isp_code'];
                $data[] = (int) $ispError['incident_count'];
            }

            return [
                'labels' => $labels,
                'datasets' => [
                    [
                        'label' => 'Incidents',
                        'data' => $data,
                        'backgroundColor' => 'rgba(255, 123, 123, 0.8)',
                        'borderColor' => 'rgba(255, 123, 123, 1)',
                        'borderWidth' => 1,
                        'borderRadius' => 4,
                    ],
                ],
            ];
        });
    }

    public function calculateCurrentUptime(): float
    {
        $cacheKey = 'dashboard_current_uptime_'.Carbon::today()->format('Y-m-d');

        return cache()->remember($cacheKey, 60, function () {
            return $this->computeCurrentUptime();
        });
    }

    private function computeCurrentUptime(): float
    {
        $today = Carbon::today();
        $now = Carbon::now();
        $totalSeconds = $today->diffInSeconds($now);

        if ($totalSeconds <= 0) {
            return 0;
        }

        $systemIds = MonitoredSystem::where('is_active', 1)->pluck('id');

        if ($systemIds->isEmpty()) {
            return 0;
        }

        $allLogs = DB::table('monitored_system_status_logs')
            ->whereIn('monitored_system_id', $systemIds)
            ->whereBetween('checked_at', [$today, $now])
            ->orderBy('monitored_system_id')
            ->orderBy('checked_at')
            ->get(['monitored_system_id', 'status', 'checked_at'])
            ->groupBy('monitored_system_id');

        $previousStatuses = DB::table('monitored_system_status_logs')
            ->select('monitored_system_id', 'status')
            ->whereIn('monitored_system_id', $systemIds)
            ->where('checked_at', '<', $today)
            ->whereIn('id', function ($query) use ($systemIds, $today) {
                $query->select(DB::raw('MAX(id)'))
                    ->from('monitored_system_status_logs')
                    ->whereIn('monitored_system_id', $systemIds)
                    ->where('checked_at', '<', $today)
                    ->groupBy('monitored_system_id');
            })
            ->get()
            ->keyBy('monitored_system_id');

        $totalUptime = 0;
        $systemCount = 0;

        foreach ($systemIds as $systemId) {
            $logs = $allLogs->get($systemId, collect());
            $upSeconds = 0;

            if ($logs->isEmpty()) {
                $upSeconds = $totalSeconds;
            } else {
                $previousLog = $previousStatuses->get($systemId);
                $firstLog = $logs->first();
                $firstCheckTime = Carbon::parse($firstLog->checked_at);

                if ($firstCheckTime->isAfter($today) && $previousLog?->status === 'Up') {
                    $upSeconds += $today->diffInSeconds($firstCheckTime);
                }

                for ($i = 0; $i < $logs->count() - 1; $i++) {
                    if ($logs[$i]->status === 'Up') {
                        $upSeconds += Carbon::parse($logs[$i]->checked_at)
                            ->diffInSeconds(Carbon::parse($logs[$i + 1]->checked_at));
                    }
                }

                $lastLog = $logs->last();
                if ($lastLog->status === 'Up') {
                    $upSeconds += Carbon::parse($lastLog->checked_at)->diffInSeconds($now);
                }
            }

            $totalUptime += ($upSeconds / $totalSeconds) * 100;
            $systemCount++;
        }

        return $systemCount > 0 ? round($totalUptime / $systemCount, 2) : 0;
    }

    public function calculateAverageUptimeForDateRange(Carbon $startDate, Carbon $endDate): float
    {
        $cacheKey = 'dashboard_avg_uptime_'.$startDate->format('Y-m-d').'_'.$endDate->format('Y-m-d');

        return cache()->remember($cacheKey, 900, function () use ($startDate, $endDate) {
            $systems = MonitoredSystem::where('is_active', 1)->pluck('id');

            if ($systems->isEmpty()) {
                return 0;
            }

            $allLogs = DB::table('monitored_system_status_logs')
                ->whereIn('monitored_system_id', $systems)
                ->whereBetween('checked_at', [$startDate, $endDate])
                ->orderBy('monitored_system_id')
                ->orderBy('checked_at')
                ->get(['monitored_system_id', 'status', 'checked_at'])
                ->groupBy('monitored_system_id');

            $previousStatuses = DB::table('monitored_system_status_logs')
                ->select('monitored_system_id', 'status')
                ->whereIn('monitored_system_id', $systems)
                ->where('checked_at', '<', $startDate)
                ->whereIn('id', function ($query) use ($systems, $startDate) {
                    $query->select(DB::raw('MAX(id)'))
                        ->from('monitored_system_status_logs')
                        ->whereIn('monitored_system_id', $systems)
                        ->where('checked_at', '<', $startDate)
                        ->groupBy('monitored_system_id');
                })
                ->get()
                ->keyBy('monitored_system_id');

            $weightedUptime = 0;
            $totalWeight = 0;
            $totalSeconds = $startDate->diffInSeconds($endDate);

            foreach ($systems as $systemId) {
                $systemLogs = $allLogs->get($systemId, collect());

                if ($systemLogs->isEmpty() || $totalSeconds <= 0) {
                    continue;
                }

                $parsedLogs = $systemLogs->map(function ($log) {
                    return [
                        'status' => $log->status,
                        'checked_at' => Carbon::parse($log->checked_at),
                    ];
                })->values();

                $upSeconds = 0;
                $previousLog = $previousStatuses->get($systemId);
                $firstCheck = $parsedLogs->first()['checked_at'];
                $hasPriorState = (bool) $previousLog;
                $knownStart = $hasPriorState ? $startDate : $firstCheck;
                $knownTotalSeconds = $knownStart->diffInSeconds($endDate);

                if ($knownTotalSeconds <= 0) {
                    continue;
                }

                $firstLog = $parsedLogs->first();
                if ($hasPriorState && $firstLog['checked_at']->isAfter($startDate)) {
                    $initialSeconds = $startDate->diffInSeconds($firstLog['checked_at']);
                    if ($previousLog->status === 'Up') {
                        $upSeconds += $initialSeconds;
                    }
                }

                for ($i = 0; $i < $parsedLogs->count() - 1; $i++) {
                    $current = $parsedLogs[$i];
                    $next = $parsedLogs[$i + 1];
                    $interval = $current['checked_at']->diffInSeconds($next['checked_at']);
                    if ($current['status'] === 'Up') {
                        $upSeconds += $interval;
                    }
                }

                $lastLog = $parsedLogs->last();
                $lastInterval = $lastLog['checked_at']->diffInSeconds($endDate);
                if ($lastLog['status'] === 'Up') {
                    $upSeconds += $lastInterval;
                }

                $uptimePercent = ($upSeconds / $knownTotalSeconds) * 100;
                $weight = $this->calculateCoverageWeight($totalSeconds, $parsedLogs->count(), $knownTotalSeconds);

                if ($weight <= 0) {
                    continue;
                }

                $weightedUptime += ($uptimePercent * $weight);
                $totalWeight += $weight;
            }

            return $totalWeight > 0 ? round($weightedUptime / $totalWeight, 2) : 0;
        });
    }

    public function getUptimeChartData(Carbon $startDate, Carbon $endDate): array
    {
        $cacheKey = 'dashboard_uptime_chart_'.$startDate->format('Y-m-d').'_'.$endDate->format('Y-m-d');

        return cache()->remember($cacheKey, 900, function () use ($startDate, $endDate) {
            $labels = [];
            $data = [];

            $systems = MonitoredSystem::where('is_active', 1)->pluck('id');

            if ($systems->isEmpty()) {
                return [
                    'labels' => [],
                    'datasets' => [['data' => []]],
                    'minUptime' => 0,
                    'maxUptime' => 100,
                ];
            }

            $allLogs = DB::table('monitored_system_status_logs')
                ->whereIn('monitored_system_id', $systems)
                ->whereBetween('checked_at', [$startDate, $endDate])
                ->orderBy('monitored_system_id')
                ->orderBy('checked_at')
                ->get(['monitored_system_id', 'status', 'checked_at'])
                ->groupBy('monitored_system_id');

            $previousStatuses = DB::table('monitored_system_status_logs')
                ->select('monitored_system_id', 'status', 'checked_at')
                ->whereIn('monitored_system_id', $systems)
                ->where('checked_at', '<', $startDate)
                ->whereIn('id', function ($query) use ($systems, $startDate) {
                    $query->select(DB::raw('MAX(id)'))
                        ->from('monitored_system_status_logs')
                        ->whereIn('monitored_system_id', $systems)
                        ->where('checked_at', '<', $startDate)
                        ->groupBy('monitored_system_id');
                })
                ->get()
                ->keyBy('monitored_system_id');

            $dailyUptimes = [];
            for ($date = $startDate->copy()->startOfDay(); $date->format('Y-m-d') <= $endDate->format('Y-m-d'); $date->addDay()) {
                $dateStr = $date->format('Y-m-d');
                $labels[] = $date->format('M j');
                $dailyUptimes[$dateStr] = [];
            }

            foreach ($systems as $systemId) {
                $systemLogs = $allLogs->get($systemId, collect());
                $previousLog = $previousStatuses->get($systemId);
                $previousStatus = $previousLog ? $previousLog->status : 'Down';
                $hasPriorState = (bool) $previousLog;

                $parsedLogs = $systemLogs->map(function ($log) {
                    return [
                        'status' => $log->status,
                        'checked_at' => Carbon::parse($log->checked_at),
                    ];
                })->values();

                // Pre-group by date to avoid O(n) filter per day
                $logsByDay = $parsedLogs->groupBy(fn ($log) => $log['checked_at']->format('Y-m-d'));

                for ($date = $startDate->copy()->startOfDay(); $date->format('Y-m-d') <= $endDate->format('Y-m-d'); $date->addDay()) {
                    $dateStr = $date->format('Y-m-d');
                    $dayStart = $date->copy()->startOfDay();
                    $isToday = $date->isToday();
                    $dayEnd = $isToday ? Carbon::now() : $date->copy()->endOfDay();
                    $totalSeconds = $dayStart->diffInSeconds($dayEnd);

                    $dayLogs = $logsByDay->get($dateStr, collect())->values();

                    $upSeconds = 0;
                    $knownTotalSeconds = $totalSeconds;

                    if ($dayLogs->isEmpty()) {
                        if (! $hasPriorState) {
                            continue;
                        }
                        if ($isToday || $previousStatus === 'Up') {
                            $upSeconds = $totalSeconds;
                        }
                    } else {
                        $firstLog = $dayLogs->first();
                        $knownStart = $hasPriorState ? $dayStart : $firstLog['checked_at'];
                        $knownTotalSeconds = $knownStart->diffInSeconds($dayEnd);

                        if ($knownTotalSeconds <= 0) {
                            continue;
                        }

                        if ($hasPriorState && $firstLog['checked_at']->isAfter($dayStart)) {
                            $initialSeconds = $dayStart->diffInSeconds($firstLog['checked_at']);
                            if ($previousStatus === 'Up') {
                                $upSeconds += $initialSeconds;
                            }
                        }

                        for ($i = 0; $i < $dayLogs->count() - 1; $i++) {
                            $current = $dayLogs[$i];
                            $next = $dayLogs[$i + 1];
                            $interval = $current['checked_at']->diffInSeconds($next['checked_at']);
                            if ($current['status'] === 'Up') {
                                $upSeconds += $interval;
                            }
                        }

                        $lastLog = $dayLogs->last();
                        $lastInterval = $lastLog['checked_at']->diffInSeconds($dayEnd);
                        if ($lastLog['status'] === 'Up') {
                            $upSeconds += $lastInterval;
                        }

                        $previousStatus = $lastLog['status'];
                        $hasPriorState = true;
                    }

                    $coverageWeight = $totalSeconds > 0 ? min(1, $knownTotalSeconds / $totalSeconds) : 0;
                    if ($coverageWeight <= 0) {
                        continue;
                    }

                    $dailyUptimes[$dateStr][$systemId] = [
                        'uptime' => ($upSeconds / $knownTotalSeconds) * 100,
                        'weight' => $coverageWeight,
                    ];
                }
            }

            foreach ($dailyUptimes as $dateStr => $systemUptimes) {
                if (! empty($systemUptimes)) {
                    $weightedSum = 0;
                    $weightSum = 0;
                    foreach ($systemUptimes as $point) {
                        $weightedSum += ($point['uptime'] * $point['weight']);
                        $weightSum += $point['weight'];
                    }
                    $data[] = $weightSum > 0 ? round($weightedSum / $weightSum, 2) : null;
                } else {
                    $data[] = null;
                }
            }

            $validData = array_filter($data, fn ($v) => $v !== null);
            $minUptime = ! empty($validData) ? max(0, min($validData) - 2) : 0;

            return [
                'labels' => $labels,
                'datasets' => [
                    [
                        'data' => $data,
                        'fill' => 'start',
                        'tension' => 0.3,
                        'pointRadius' => 4,
                        'backgroundColor' => 'rgba(84, 182, 218, 0.35)',
                        'borderColor' => 'rgba(21, 68, 210, 1)',
                        'pointBackgroundColor' => 'rgba(84, 182, 218, 1)',
                    ],
                ],
                'minUptime' => $minUptime,
                'maxUptime' => 100,
            ];
        });
    }

    public function getSiteUptimeChartData(int $systemId, Carbon $startDate, Carbon $endDate, ?Carbon $now = null): array
    {
        $now = $now ?? Carbon::now();

        $allLogs = DB::table('monitored_system_status_logs')
            ->where('monitored_system_id', $systemId)
            ->whereBetween('checked_at', [$startDate, $endDate])
            ->orderBy('checked_at')
            ->get(['status', 'checked_at']);

        $previousLog = DB::table('monitored_system_status_logs')
            ->select('status', 'checked_at')
            ->where('monitored_system_id', $systemId)
            ->where('checked_at', '<', $startDate)
            ->orderBy('checked_at', 'desc')
            ->first();

        $previousStatus = $previousLog ? $previousLog->status : 'Down';
        $hasPriorState = (bool) $previousLog;

        $parsedLogs = $allLogs->map(function ($log) {
            return [
                'status' => $log->status,
                'checked_at' => Carbon::parse($log->checked_at),
            ];
        })->values();

        $labels = [];
        $data = [];

        for ($date = $startDate->copy()->startOfDay(); $date->format('Y-m-d') <= $endDate->format('Y-m-d'); $date->addDay()) {
            $labels[] = $date->format('M j');
            $dayStart = $date->copy()->startOfDay();
            $isToday = $date->format('Y-m-d') === $now->format('Y-m-d');
            $dayEnd = $isToday ? $now->copy() : $date->copy()->endOfDay();
            $totalSeconds = $dayStart->diffInSeconds($dayEnd);

            $dayLogs = $parsedLogs->filter(function ($log) use ($dayStart, $dayEnd) {
                return $log['checked_at']->gte($dayStart) && $log['checked_at']->lte($dayEnd);
            })->values();

            $upSeconds = 0;
            $knownTotalSeconds = $totalSeconds;

            if ($dayLogs->isEmpty()) {
                if (! $hasPriorState) {
                    $data[] = null;

                    continue;
                }
                if ($previousStatus === 'Up') {
                    $upSeconds = $totalSeconds;
                }
            } else {
                $firstLog = $dayLogs->first();
                $knownStart = $hasPriorState ? $dayStart : $firstLog['checked_at'];
                $knownTotalSeconds = $knownStart->diffInSeconds($dayEnd);

                if ($knownTotalSeconds <= 0) {
                    $data[] = null;

                    continue;
                }

                if ($hasPriorState && $firstLog['checked_at']->isAfter($dayStart)) {
                    $initialSeconds = $dayStart->diffInSeconds($firstLog['checked_at']);
                    if ($previousStatus === 'Up') {
                        $upSeconds += $initialSeconds;
                    }
                }

                for ($i = 0; $i < $dayLogs->count() - 1; $i++) {
                    $current = $dayLogs[$i];
                    $next = $dayLogs[$i + 1];
                    $interval = $current['checked_at']->diffInSeconds($next['checked_at']);
                    if ($current['status'] === 'Up') {
                        $upSeconds += $interval;
                    }
                }

                $lastLog = $dayLogs->last();
                $lastInterval = $lastLog['checked_at']->diffInSeconds($dayEnd);
                if ($lastLog['status'] === 'Up') {
                    $upSeconds += $lastInterval;
                }

                $previousStatus = $lastLog['status'];
                $hasPriorState = true;
            }

            $uptimePercent = $knownTotalSeconds > 0 ? ($upSeconds / $knownTotalSeconds) * 100 : 0;
            $data[] = round($uptimePercent, 2);
        }

        $validData = array_filter($data, fn ($v) => $v !== null);
        $minUptime = ! empty($validData) ? max(0, min($validData) - 2) : 0;

        return [
            'labels' => $labels,
            'datasets' => [
                [
                    'data' => $data,
                    'fill' => 'start',
                    'tension' => 0.3,
                    'pointRadius' => 4,
                    'backgroundColor' => 'rgba(84, 182, 218, 0.35)',
                    'borderColor' => 'rgba(21, 68, 210, 1)',
                    'pointBackgroundColor' => 'rgba(84, 182, 218, 1)',
                ],
            ],
            'minUptime' => $minUptime,
            'maxUptime' => 100,
        ];
    }

    public function calculateSiteCurrentUptime(int $systemId, ?Carbon $now = null): float
    {
        $now = $now ?? Carbon::now();
        $today = $now->copy()->startOfDay();
        $totalSeconds = $today->diffInSeconds($now);

        if ($totalSeconds === 0) {
            return 0;
        }

        $logs = DB::table('monitored_system_status_logs')
            ->where('monitored_system_id', $systemId)
            ->whereBetween('checked_at', [$today, $now])
            ->orderBy('checked_at')
            ->get(['status', 'checked_at']);

        $previousLog = DB::table('monitored_system_status_logs')
            ->where('monitored_system_id', $systemId)
            ->where('checked_at', '<', $today)
            ->orderBy('checked_at', 'desc')
            ->first(['status', 'checked_at']);

        $upSeconds = 0;
        $knownTotalSeconds = $totalSeconds;

        if ($logs->isEmpty()) {
            if ($previousLog) {
                if ($previousLog->status === 'Up') {
                    $upSeconds = $totalSeconds;
                }
            } else {
                // No status-log history at all (e.g. a BeaconX system that has never
                // flipped Down/Up — CheckHeartbeats only logs on state transitions).
                // Fall back to the system's live status instead of assuming 0% uptime.
                $system = MonitoredSystem::find($systemId);
                if ($system && $system->is_online) {
                    $upSeconds = $totalSeconds;
                }
            }
        } else {
            $firstLog = $logs->first();
            $firstCheckTime = Carbon::parse($firstLog->checked_at);

            if (! $previousLog) {
                $knownTotalSeconds = $firstCheckTime->diffInSeconds($now);
            }

            if ($knownTotalSeconds <= 0) {
                return 0;
            }

            if ($previousLog && $firstCheckTime->isAfter($today)) {
                $initialSeconds = $today->diffInSeconds($firstCheckTime);
                if ($previousLog->status === 'Up') {
                    $upSeconds += $initialSeconds;
                }
            }

            for ($i = 0; $i < $logs->count() - 1; $i++) {
                $current = $logs[$i];
                $next = $logs[$i + 1];
                $currentTime = Carbon::parse($current->checked_at);
                $nextTime = Carbon::parse($next->checked_at);
                $interval = $currentTime->diffInSeconds($nextTime);
                if ($current->status === 'Up') {
                    $upSeconds += $interval;
                }
            }

            $lastLog = $logs->last();
            $lastCheckTime = Carbon::parse($lastLog->checked_at);
            $lastInterval = $lastCheckTime->diffInSeconds($now);
            if ($lastLog->status === 'Up') {
                $upSeconds += $lastInterval;
            }
        }

        return round(($upSeconds / $knownTotalSeconds) * 100, 2);
    }

    private function calculateCoverageWeight(int $totalSeconds, int $sampleCount, int $knownSeconds): float
    {
        if ($totalSeconds <= 0 || $sampleCount <= 1 || $knownSeconds <= 0) {
            return 0.0;
        }

        $temporalCoverage = min(1, $knownSeconds / $totalSeconds);
        $sampleCoverage = min(1, $sampleCount / self::UPTIME_BASELINE_MIN_CHECKS);

        return sqrt($temporalCoverage * $sampleCoverage);
    }
}
