<?php

namespace App\Http\Controllers;

use Illuminate\View\View;
use App\Models\Alert;
use App\Models\UptimeLog;
use Illuminate\Http\Request;
use App\Models\EmailProcessing;
use App\Models\MonitoredSystem;
use App\Models\TelegramActivity;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Models\Error;
use Carbon\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class DashboardsController extends Controller
{
    private const UPTIME_BASELINE_MIN_CHECKS = 12;

    public function recentalerts(): Response
    {
        $this->authorize('viewAny', Alert::class);

        $alerts = Alert::latest()->take(20)->get();
        return Inertia::render('RecentAlerts', [
            'alerts' => $alerts
        ]);
    }

    public function telegramactivity(Request $request): Response
    {
        $this->authorize('viewAny', MonitoredSystem::class);

        $search = $request->get('search');
        $perPage = $request->get('per_page', 15);

        $query = TelegramActivity::query()
            ->when($search, function ($query, $search) {
                $query->where('message_text', 'like', "%{$search}%");
            })
            ->orderBy('sent_at', 'desc');

        $telegram = $query->paginate($perPage)->withQueryString();

        $telegram->getCollection()->transform(function ($t) {
            $t->time = $t->sent_at->diffForHumans();
            return $t;
        });

        return Inertia::render('TelegramActivity/Index', [
            'telegram' => $telegram,
            'filters' => [
                'search' => $search,
                'per_page' => $perPage,
            ],
        ]);
    }

    public function showtelegramactivity(TelegramActivity $telegramActivity): Response
    {
        $this->authorize('viewAny', MonitoredSystem::class);

        return Inertia::render('TelegramActivity/Show', [
            'activity' => [
                'id' => $telegramActivity->id,
                'message_text' => $telegramActivity->message_text,
                'sent_at' => $telegramActivity->sent_at,
                'formatted_sent_at' => $telegramActivity->sent_at->format('M j, Y \a\t g:i A'),
                'time_ago' => $telegramActivity->sent_at->diffForHumans(),
            ]
        ]);
    }

    /**
     * Get errors per ISP chart data for active monitored sites within the date range
     */
    private function getErrorsPerIspChartData(Carbon $startDate, Carbon $endDate): array
    {
        $methodStart = microtime(true);
        Log::info('getErrorsPerIspChartData START', [
            'start' => $startDate->toDateTimeString(),
            'end' => $endDate->toDateTimeString(),
        ]);

        // Cache for 5 minutes to avoid repeated expensive queries
        $cacheKey = 'dashboard_isp_errors_' . $startDate->format('Y-m-d') . '_' . $endDate->format('Y-m-d');

        if (cache()->has($cacheKey)) {
            Log::info('getErrorsPerIspChartData CACHED', ['duration' => microtime(true) - $methodStart]);
        }

        return cache()->remember($cacheKey, 300, function () use ($startDate, $endDate, $methodStart) {
            Log::info('getErrorsPerIspChartData QUERY START', ['time_so_far' => microtime(true) - $methodStart]);

            // Fetch active systems with their ISPs
            $systems = MonitoredSystem::where('is_active', true)
                ->with('isp')
                ->whereHas('isp', function ($query) {
                    $query->where('is_active', true);
                })
                ->get();

            // Group systems by ISP code
            $systemsByIsp = $systems->groupBy('isp.code');

            $ispIncidents = [];

            foreach ($systemsByIsp as $ispCode => $ispSystems) {
                $totalIncidents = 0;
                foreach ($ispSystems as $system) {
                    $totalIncidents += $this->countIncidentsForSystem($system->id, $startDate, $endDate);
                }
                $ispIncidents[] = [
                    'isp_code' => $ispCode,
                    'isp_name' => $ispSystems->first()->isp->name,
                    'incident_count' => $totalIncidents
                ];
            }

            // Sort by incident count descending
            usort($ispIncidents, fn($a, $b) => $b['incident_count'] <=> $a['incident_count']);

            Log::info('getErrorsPerIspChartData QUERY COMPLETE', [
                'systems_processed' => $systems->count(),
                'isps_processed' => count($ispIncidents)
            ]);

            // Prepare data for horizontal bar chart
            $labels = [];
            $data = [];

            foreach ($ispIncidents as $ispError) {
                $labels[] = $ispError['isp_code'];
                $data[] = (int) $ispError['incident_count'];
            }

            Log::info('getErrorsPerIspChartData COMPLETE', ['total_duration' => microtime(true) - $methodStart]);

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
                    ]
                ]
            ];
        });
    }

    /**
     * Count downtime incidents for a specific system within a date range
     */
    private function countIncidentsForSystem(int $systemId, Carbon $startDate, Carbon $endDate): int
    {
        $statusLogs = DB::table('monitored_system_status_logs')
            ->where('monitored_system_id', $systemId)
            ->whereBetween('checked_at', [$startDate, $endDate])
            ->orderBy('checked_at')
            ->pluck('status');

        $incidentCount = 0;
        $previousStatus = null;

        foreach ($statusLogs as $status) {
            if ($previousStatus === 'Down' && $status === 'Up') {
                $incidentCount++;
            }
            $previousStatus = $status;
        }

        return $incidentCount;
    }

    /**
     * Calculate current uptime for today across all active systems
     * Uses time-based calculation for accuracy (not check-based)
     */
    private function calculateCurrentUptime(): float
    {
        $methodStart = microtime(true);
        // Log::info('calculateCurrentUptime START');

        $today = Carbon::today();
        $now = Carbon::now();

        $systems = MonitoredSystem::where('is_active', 1)->get();
        // Log::info('calculateCurrentUptime systems fetched', ['count' => $systems->count(), 'duration_ms' => round((microtime(true) - $methodStart) * 1000, 2)]);

        if ($systems->isEmpty()) {
            return 0;
        }

        $totalUptime = 0;
        $systemCount = 0;
        $totalSeconds = $today->diffInSeconds($now);

        foreach ($systems as $system) {
            // Get all logs for this system from start of today to now
            $logs = DB::table('monitored_system_status_logs')
                ->where('monitored_system_id', $system->id)
                ->whereBetween('checked_at', [$today, $now])
                ->orderBy('checked_at')
                ->get(['status', 'checked_at']);

            $upSeconds = 0;

            if ($logs->isEmpty()) {
                // No logs today - assume system is up (100% uptime)
                $upSeconds = $totalSeconds;
            } else {
                // Get the status before today started
                $previousLog = DB::table('monitored_system_status_logs')
                    ->where('monitored_system_id', $system->id)
                    ->where('checked_at', '<', $today)
                    ->orderBy('checked_at', 'desc')
                    ->first(['status', 'checked_at']);

                // If first log is after today started, calculate initial period
                $firstLog = $logs->first();
                $firstCheckTime = Carbon::parse($firstLog->checked_at);

                if ($firstCheckTime->isAfter($today)) {
                    $initialSeconds = $today->diffInSeconds($firstCheckTime);
                    if ($previousLog && $previousLog->status === 'Up') {
                        $upSeconds += $initialSeconds;
                    }
                }

                // Calculate time between consecutive checks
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

                // Add time from last check to now
                $lastLog = $logs->last();
                $lastCheckTime = Carbon::parse($lastLog->checked_at);
                $lastInterval = $lastCheckTime->diffInSeconds($now);

                if ($lastLog->status === 'Up') {
                    $upSeconds += $lastInterval;
                }
            }

            // Calculate percentage for this system
            $uptimePercent = ($upSeconds / $totalSeconds) * 100;
            $totalUptime += $uptimePercent;
            $systemCount++;
        }

        $result = $systemCount > 0 ? round($totalUptime / $systemCount, 2) : 0;
        // Log::info('calculateCurrentUptime COMPLETE', ['duration' => microtime(true) - $methodStart, 'result' => $result]);
        return $result;
    }

    /**
     * Calculate average uptime across all active systems for the date range
     * Uses time-based calculation for accuracy (not check-based)
     */
    private function calculateAverageUptimeForDateRange(Carbon $startDate, Carbon $endDate): float
    {
        $methodStart = microtime(true);
        // Log::info('calculateAverageUptimeForDateRange START', [
        //     'start' => $startDate->toDateTimeString(),
        //     'end' => $endDate->toDateTimeString()
        // ]);

        // Cache for 15 minutes to prevent timeout during auto-refresh
        $cacheKey = 'dashboard_avg_uptime_' . $startDate->format('Y-m-d') . '_' . $endDate->format('Y-m-d');

        return cache()->remember($cacheKey, 900, function () use ($startDate, $endDate, $methodStart) {
            $systems = MonitoredSystem::where('is_active', 1)->pluck('id');
            Log::info('calculateAverageUptimeForDateRange systems fetched', ['count' => $systems->count()]);

            if ($systems->isEmpty()) {
                return 0;
            }

            // Bulk fetch all logs in ONE query
            $logsQueryStart = microtime(true);
            $allLogs = DB::table('monitored_system_status_logs')
                ->whereIn('monitored_system_id', $systems)
                ->whereBetween('checked_at', [$startDate, $endDate])
                ->orderBy('monitored_system_id')
                ->orderBy('checked_at')
                ->get(['monitored_system_id', 'status', 'checked_at'])
                ->groupBy('monitored_system_id');
            // Log::info('calculateAverageUptimeForDateRange logs fetched', [
            //     'duration_ms' => round((microtime(true) - $logsQueryStart) * 1000, 2),
            //     'total_logs' => $allLogs->flatten()->count()
            // ]);

            // Bulk fetch previous statuses in ONE query
            $prevQueryStart = microtime(true);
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
            // Log::info('calculateAverageUptimeForDateRange previous statuses fetched', [
            //     'duration_ms' => round((microtime(true) - $prevQueryStart) * 1000, 2)
            // ]);

            $weightedUptime = 0;
            $totalWeight = 0;
            $totalSeconds = $startDate->diffInSeconds($endDate);

            $processingStart = microtime(true);
            foreach ($systems as $systemId) {
                $systemLogs = $allLogs->get($systemId, collect());

                if ($systemLogs->isEmpty() || $totalSeconds <= 0) {
                    continue;
                }

                // Pre-parse timestamps once for this system
                $parsedLogs = $systemLogs->map(function ($log) {
                    return [
                        'status' => $log->status,
                        'checked_at' => Carbon::parse($log->checked_at)
                    ];
                })->values();

                $upSeconds = 0;
                $previousLog = $previousStatuses->get($systemId);
                $firstCheck = $parsedLogs->first()['checked_at'];
                $hasPriorState = (bool) $previousLog;

                // If we have no prior state before range start, only score the known window.
                $knownStart = $hasPriorState ? $startDate : $firstCheck;
                $knownTotalSeconds = $knownStart->diffInSeconds($endDate);

                if ($knownTotalSeconds <= 0) {
                    continue;
                }

                // If first log is after range start, calculate initial period
                $firstLog = $parsedLogs->first();
                if ($hasPriorState && $firstLog['checked_at']->isAfter($startDate)) {
                    $initialSeconds = $startDate->diffInSeconds($firstLog['checked_at']);
                    if ($previousLog->status === 'Up') {
                        $upSeconds += $initialSeconds;
                    }
                }

                // Calculate time between consecutive checks
                for ($i = 0; $i < $parsedLogs->count() - 1; $i++) {
                    $current = $parsedLogs[$i];
                    $next = $parsedLogs[$i + 1];
                    $interval = $current['checked_at']->diffInSeconds($next['checked_at']);

                    if ($current['status'] === 'Up') {
                        $upSeconds += $interval;
                    }
                }

                // Add time from last check to end date
                $lastLog = $parsedLogs->last();
                $lastInterval = $lastLog['checked_at']->diffInSeconds($endDate);

                if ($lastLog['status'] === 'Up') {
                    $upSeconds += $lastInterval;
                }

                // Calculate percentage for this system
                $uptimePercent = ($upSeconds / $knownTotalSeconds) * 100;
                $weight = $this->calculateCoverageWeight($totalSeconds, $parsedLogs->count(), $knownTotalSeconds);

                if ($weight <= 0) {
                    continue;
                }

                $weightedUptime += ($uptimePercent * $weight);
                $totalWeight += $weight;
            }

            // Log::info('calculateAverageUptimeForDateRange processing complete', [
            //     'processing_duration_ms' => round((microtime(true) - $processingStart) * 1000, 2)
            // ]);

            $result = $totalWeight > 0 ? round($weightedUptime / $totalWeight, 2) : 0;
            // Log::info('calculateAverageUptimeForDateRange COMPLETE', [
            //     'total_duration' => microtime(true) - $methodStart,
            //     'result' => $result
            // ]);
            return $result;
        });
    }

    /**
     * Calculate a coverage-based weight for site uptime contribution.
     * Uses geometric mean of temporal and sample coverage so low-history sites
     * have limited effect on the dashboard average.
     */
    private function calculateCoverageWeight(int $totalSeconds, int $sampleCount, int $knownSeconds): float
    {
        if ($totalSeconds <= 0 || $sampleCount <= 1 || $knownSeconds <= 0) {
            return 0.0;
        }

        $temporalCoverage = min(1, $knownSeconds / $totalSeconds);
        $sampleCoverage = min(1, $sampleCount / self::UPTIME_BASELINE_MIN_CHECKS);

        return sqrt($temporalCoverage * $sampleCoverage);
    }

    /**
     * Get uptime chart data for the specified date range from status logs
     * Uses time-based calculation for accuracy (not check-based)
     * Calculates average uptime across all active systems per day
     */
    private function getUptimeChartData(Carbon $startDate, Carbon $endDate): array
    {
        $methodStart = microtime(true);
        // Log::info('getUptimeChartData START', [
        //     'start' => $startDate->toDateTimeString(),
        //     'end' => $endDate->toDateTimeString()
        // ]);

        // Cache for 15 minutes to prevent timeout during auto-refresh
        $cacheKey = 'dashboard_uptime_chart_' . $startDate->format('Y-m-d') . '_' . $endDate->format('Y-m-d');

        // if (cache()->has($cacheKey)) {
        //     Log::info('getUptimeChartData CACHED', ['duration' => microtime(true) - $methodStart]);
        // }

        return cache()->remember($cacheKey, 900, function () use ($startDate, $endDate, $methodStart) {
            // Create arrays for chart
            $labels = [];
            $data = [];

            $systems = MonitoredSystem::where('is_active', 1)->pluck('id');
            // Log::info('getUptimeChartData systems fetched', ['count' => $systems->count()]);

            if ($systems->isEmpty()) {
                return [
                    'labels' => [],
                    'datasets' => [['data' => []]],
                    'minUptime' => 0,
                    'maxUptime' => 100
                ];
            }

            // Fetch ALL logs for ALL systems in the date range in ONE query
            $logsQueryStart = microtime(true);
            $allLogs = DB::table('monitored_system_status_logs')
                ->whereIn('monitored_system_id', $systems)
                ->whereBetween('checked_at', [$startDate, $endDate])
                ->orderBy('monitored_system_id')
                ->orderBy('checked_at')
                ->get(['monitored_system_id', 'status', 'checked_at'])
                ->groupBy('monitored_system_id');
            // Log::info('getUptimeChartData all logs fetched', [
            //     'duration' => microtime(true) - $logsQueryStart,
            //     'total_logs' => $allLogs->flatten()->count()
            // ]);

            // Fetch previous status for each system (before start date) in ONE query
            $prevQueryStart = microtime(true);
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
            // Log::info('getUptimeChartData previous statuses fetched', [
            //     'duration' => microtime(true) - $prevQueryStart,
            //     'count' => $previousStatuses->count()
            // ]);

            // Initialize daily data structure
            $dailyUptimes = []; // [date][systemId] => ['uptime' => float, 'weight' => float]
            for ($date = $startDate->copy()->startOfDay(); $date->format('Y-m-d') <= $endDate->format('Y-m-d'); $date->addDay()) {
                $dateStr = $date->format('Y-m-d');
                $labels[] = $date->format('M j');
                $dailyUptimes[$dateStr] = [];
            }
            // Log::info('getUptimeChartData starting processing loop', [
            //     'systems_to_process' => $systems->count(),
            //     'days_to_process' => count($dailyUptimes)
            // ]);
            $processingStart = microtime(true);

            // Process each system's logs ONCE and distribute to daily buckets
            foreach ($systems as $systemId) {
                $systemLogs = $allLogs->get($systemId, collect());
                $previousLog = $previousStatuses->get($systemId);
                $previousStatus = $previousLog ? $previousLog->status : 'Down';
                $hasPriorState = (bool) $previousLog;

                // Pre-parse all timestamps for this system ONCE
                $parsedLogs = $systemLogs->map(function ($log) {
                    return [
                        'status' => $log->status,
                        'checked_at' => Carbon::parse($log->checked_at)
                    ];
                })->values();

                // Calculate uptime for each day for this system
                for ($date = $startDate->copy()->startOfDay(); $date->format('Y-m-d') <= $endDate->format('Y-m-d'); $date->addDay()) {
                    $dateStr = $date->format('Y-m-d');
                    $dayStart = $date->copy()->startOfDay();
                    $isToday = $date->isToday();
                    $dayEnd = $isToday ? Carbon::now() : $date->copy()->endOfDay();
                    $totalSeconds = $dayStart->diffInSeconds($dayEnd);

                    // Filter logs for this specific day
                    $dayLogs = $parsedLogs->filter(function ($log) use ($dayStart, $dayEnd) {
                        return $log['checked_at']->gte($dayStart) && $log['checked_at']->lte($dayEnd);
                    })->values();

                    $upSeconds = 0;
                    $knownTotalSeconds = $totalSeconds;

                    if ($dayLogs->isEmpty()) {
                        // Without prior state and no checks, this day is unknown for this system.
                        if (!$hasPriorState) {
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

                        // Calculate initial period if first log is after day start
                        if ($hasPriorState && $firstLog['checked_at']->isAfter($dayStart)) {
                            $initialSeconds = $dayStart->diffInSeconds($firstLog['checked_at']);
                            if ($previousStatus === 'Up') {
                                $upSeconds += $initialSeconds;
                            }
                        }

                        // Calculate intervals between consecutive checks
                        for ($i = 0; $i < $dayLogs->count() - 1; $i++) {
                            $current = $dayLogs[$i];
                            $next = $dayLogs[$i + 1];
                            $interval = $current['checked_at']->diffInSeconds($next['checked_at']);

                            if ($current['status'] === 'Up') {
                                $upSeconds += $interval;
                            }
                        }

                        // Add time from last check to day end
                        $lastLog = $dayLogs->last();
                        $lastInterval = $lastLog['checked_at']->diffInSeconds($dayEnd);
                        if ($lastLog['status'] === 'Up') {
                            $upSeconds += $lastInterval;
                        }

                        // Update previous status for next day
                        $previousStatus = $lastLog['status'];
                        $hasPriorState = true;
                    }

                    // Store uptime percentage for this system on this day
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

            // Calculate average uptime across all systems for each day
            foreach ($dailyUptimes as $dateStr => $systemUptimes) {
                if (!empty($systemUptimes)) {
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

            // Log::info('getUptimeChartData processing complete', ['processing_duration' => microtime(true) - $processingStart]);

            // Calculate min and max for chart scaling
            $validData = array_filter($data, function ($value) {
                return $value !== null;
            });

            $minUptime = !empty($validData) ? min($validData) : 0;
            $maxUptime = 100;

            // Adjust min for better visualization (add some padding)
            $minUptime = max(0, $minUptime - 2);

            // Log::info('getUptimeChartData COMPLETE', ['total_duration' => microtime(true) - $methodStart]);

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
                    ]
                ],
                'minUptime' => $minUptime,
                'maxUptime' => $maxUptime
            ];
        });
    }

    public function index(Request $request): Response
    {
        $indexStart = microtime(true);
        Log::info('============ DASHBOARD INDEX START ============');

        // Check if user can view dashboard
        if (!auth()->user()->hasPermissionTo('view dashboard')) {
            abort(403);
        }

        // Get date range from request, default to last 30 days
        $startDate = $request->get('start_date') ? Carbon::parse($request->get('start_date'))->startOfDay() : Carbon::now()->subDays(30)->startOfDay();
        $endDate = $request->get('end_date') ? Carbon::parse($request->get('end_date'))->endOfDay() : Carbon::now()->endOfDay();

        Log::info('Dashboard date range', [
            'request_start' => $request->get('start_date'),
            'request_end' => $request->get('end_date'),
            'parsed_start' => $startDate->toDateTimeString(),
            'parsed_end' => $endDate->toDateTimeString(),
        ]);

        // Load monitored systems
        $systems = MonitoredSystem::where('is_active', 1)
            ->with('isp')
            ->orderBy('uptime_30d', 'asc')
            ->get()
            ->map(function ($t) {
                $t->last_checked = $t->last_checked_at
                    ? Carbon::parse($t->last_checked_at)->format('d M Y H:i')
                    : 'Never';
                return $t;
            });

        // Count incidents for each system in the last 24 hours
        $start24h = now()->subDay();
        $end24h = now();
        $totalIncidents = 0;
        foreach ($systems as $system) {
            $incidents = $this->countIncidentsForSystem($system->id, $start24h, $end24h);
            $system->status_logs_count_24h = $incidents;
            $totalIncidents += $incidents;
        }

        // Order systems by incidents descending
        $systems = $systems->sortByDesc('status_logs_count_24h')->values();

        // // Get uptime data for the specified date range
        // Log::info('INDEX calling getUptimeChartData');
        $uptimeStart = microtime(true);
        $uptimeChartData = $this->getUptimeChartData($startDate, $endDate);
        // Log::info('INDEX getUptimeChartData returned', ['duration' => microtime(true) - $uptimeStart]);

        // Get errors per ISP data for the specified date range
        Log::info('INDEX calling getErrorsPerIspChartData');
        $ispStart = microtime(true);
        $errorsPerIspChartData = $this->getErrorsPerIspChartData($startDate, $endDate);
        Log::info('INDEX getErrorsPerIspChartData returned', ['duration' => microtime(true) - $ispStart]);

        $emailData = EmailProcessing::orderBy('process_date')->get();
        $alerts = Alert::latest()->take(5)->get();
        $telegram = TelegramActivity::orderBy('sent_at', 'desc')->take(5)->get()->map(function ($t) {
            $t->time = $t->sent_at->diffForHumans();
            return $t;
        });
        $errorData = Error::orderby('occurred_at')->get();

        // Calculate email totals for today and yesterday
        $today = Carbon::today();
        $yesterday = Carbon::yesterday();

        $todayEmailTotal = EmailProcessing::whereDate('process_date', $today)
            ->sum('emails_processed');

        $yesterdayEmailTotal = EmailProcessing::whereDate('process_date', $yesterday)
            ->sum('emails_processed');

        // Calculate if today was more or less than yesterday
        $emailTrend = 'same';
        $emailDifference = 0;
        if ($todayEmailTotal > $yesterdayEmailTotal) {
            $emailTrend = 'up';
            $emailDifference = $todayEmailTotal - $yesterdayEmailTotal;
        } elseif ($todayEmailTotal < $yesterdayEmailTotal) {
            $emailTrend = 'down';
            $emailDifference = $yesterdayEmailTotal - $todayEmailTotal;
        }

        // Calculate average uptime from active systems using time-based calculation for the selected date range
        // Log::info('INDEX calling calculateAverageUptimeForDateRange');
        $avgStart = microtime(true);
        $avgUptime = $this->calculateAverageUptimeForDateRange($startDate, $endDate);
        // Log::info('INDEX calculateAverageUptimeForDateRange returned', ['duration' => microtime(true) - $avgStart]);

        // Calculate current uptime for today
        // Log::info('INDEX calling calculateCurrentUptime');
        $currentStart = microtime(true);
        $currentUptime = $this->calculateCurrentUptime();
        // Log::info('INDEX calculateCurrentUptime returned', ['duration' => microtime(true) - $currentStart]);

        // Count systems by status
        $onlineSystems = MonitoredSystem::where('is_active', 1)->where('is_online', 1)->count();
        $totalActiveSystems = MonitoredSystem::where('is_active', 1)->count();

        $summary = [
            'total_systems' => $systems->count(),
            'online_systems' => $onlineSystems,
            'total_active_systems' => $totalActiveSystems,
            'errors_last_24h' => $totalIncidents,
            'total_emails' => $todayEmailTotal,
            'yesterday_emails' => $yesterdayEmailTotal,
            'email_trend' => $emailTrend,
            'email_difference' => $emailDifference,
            'average_uptime' => round($avgUptime, 2),
            'current_uptime' => $currentUptime,
        ];

        Log::info('============ DASHBOARD INDEX COMPLETE ============', [
            'total_duration' => microtime(true) - $indexStart,
            'duration_seconds' => round(microtime(true) - $indexStart, 2)
        ]);

        return Inertia::render('Dashboard', [
            'systems' => $systems,
            'uptimeChartData' => $uptimeChartData,
            'errorsPerIspChartData' => $errorsPerIspChartData,
            'emailData' => $emailData,
            'alerts' => $alerts,
            'telegram' => $telegram,
            'summary' => $summary,
            'errorData' => $errorData,
            'dateRange' => [
                'start_date' => $startDate->format('Y-m-d'),
                'end_date' => $endDate->format('Y-m-d'),
            ],
        ]);
    }
}
