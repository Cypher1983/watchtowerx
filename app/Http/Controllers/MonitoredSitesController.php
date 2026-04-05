<?php

namespace App\Http\Controllers;

use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemActiveLog;
use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Http\Requests\StoreMonitoredSiteRequest;
use App\Http\Requests\UpdateMonitoredSiteRequest;
use App\Models\EmailProcessing;
use App\Models\Alert;
use App\Models\Error;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class MonitoredSitesController extends Controller
{
    public function dashboard(Request $request, $system_id = null)
    {
        $this->authorize('viewAny', MonitoredSystem::class);

        // Capture current time once for consistency across calculations
        $now = Carbon::now();

        // Get date range from request, default to last 30 days
        $startDate = $request->get('start_date') ? Carbon::parse($request->get('start_date'))->startOfDay() : $now->copy()->subDays(30)->startOfDay();

        // For end date: if provided and it's today, use $now; otherwise use end of day
        if ($request->get('end_date')) {
            $parsedEndDate = Carbon::parse($request->get('end_date'));
            $endDate = $parsedEndDate->isToday() ? $now->copy() : $parsedEndDate->endOfDay();
        } else {
            $endDate = $now->copy();
        }

        // Get the specific monitored system
        $system = MonitoredSystem::with(['isp', 'alerts' => function ($query) {
            $query->latest()->take(10);
        }])
            ->findOrFail($system_id);

        // Format the system data
        $system->last_checked = $system->last_checked_at
            ? Carbon::parse($system->last_checked_at)->format('d M Y H:i')
            : 'Never';
        $system->errors_24h = $this->countIncidentsForSystem($system_id, $now->copy()->subDay(), $now);

        // Get all monitored systems for the dropdown
        $allSystems = MonitoredSystem::with('isp')
            ->orderBy('name')
            ->get()
            ->map(function ($t) use ($now) {
                $t->last_checked = $t->last_checked_at
                    ? Carbon::parse($t->last_checked_at)->format('d M Y H:i')
                    : 'Never';
                $t->status_logs_count_24h = $this->countIncidentsForSystem($t->id, $now->copy()->subDay(), $now);
                return $t;
            });

        // Get site-specific uptime data for the specified date range
        // Pass $now to ensure chart and current uptime use the same timestamp
        $uptimeChartData = $this->getSiteUptimeChartData($system_id, $startDate, $endDate, $now);

        // Calculate current uptime for today using the same $now timestamp
        $currentUptime = $this->calculateSiteCurrentUptime($system_id, $now);

        // DEBUG: Log the values to identify discrepancy
        \Log::info("Dashboard Uptime Comparison", [
            'system_id' => $system_id,
            'now' => $now->toDateTimeString(),
            'current_uptime' => $currentUptime,
            'chart_today_value' => end($uptimeChartData['datasets'][0]['data']),
            'chart_labels' => $uptimeChartData['labels'],
        ]);

        // Get site-specific alerts and telegram activities
        $alerts = $system->alerts;

        // Get recent health logs for the system (last 24 hours)
        $healthLogs = $system->healthLogs()
            ->where('created_at', '>=', $now->copy()->subDay())
            ->orderBy('created_at', 'desc')
            ->take(20)
            ->get()
            ->map(function ($log) {
                return [
                    'id' => $log->id,
                    'cpu_usage' => $log->cpu_usage,
                    'ram_usage' => $log->ram_usage,
                    'disk_usage' => $log->disk_usage,
                    'status' => $log->status,
                    'timestamp' => $log->created_at->format('H:i'),
                    'meta_data' => $log->meta_data,
                ];
            });

        // Get latest health metrics for summary
        $latestHealth = $system->healthLogs()
            ->latest()
            ->first();

        // Process log files and database metrics from meta_data
        $systemMetrics = null;
        if ($latestHealth && isset($latestHealth->meta_data)) {
            $metaData = $latestHealth->meta_data;

            // Extract and format log files
            $logs = isset($metaData['logs']) ? $metaData['logs'] : [];
            $totalLogSize = array_sum($logs);

            // Format log files for frontend
            $formattedLogs = [];
            foreach ($logs as $filename => $size) {
                $formattedLogs[] = [
                    'filename' => $filename,
                    'size' => $size,
                    'size_formatted' => $this->formatBytes($size),
                ];
            }

            // Sort logs by size descending
            usort($formattedLogs, function ($a, $b) {
                return $b['size'] - $a['size'];
            });

            $systemMetrics = [
                'logs' => $formattedLogs,
                'total_log_size' => $totalLogSize,
                'total_log_size_formatted' => $this->formatBytes($totalLogSize),
                'failed_jobs' => $metaData['failed_jobs'] ?? 0,
                'pending_jobs' => $metaData['pending_jobs'] ?? 0,
                'processed_jobs_today' => $metaData['processed_jobs_today'] ?? 0,
                'sessions' => $metaData['sessions'] ?? 0,
                'database' => isset($metaData['database']) ? [
                    'status' => $metaData['database']['status'] ?? 'unknown',
                    'latency_ms' => isset($metaData['database']['latency_ms']) ? round($metaData['database']['latency_ms'], 2) : null,
                    'locks' => $metaData['database']['locks'] ?? 0,
                ] : null,
                'cache' => isset($metaData['cache']) ? [
                    'driver' => $metaData['cache']['driver'] ?? 'unknown',
                    'size' => $metaData['cache']['size'] ?? 0,
                    'hits' => $metaData['cache']['hits'] ?? 0,
                    'misses' => $metaData['cache']['misses'] ?? 0,
                ] : null,
                'timestamp' => $metaData['timestamp'] ?? $latestHealth->created_at,
            ];
        }

        // Get site-specific error data for the specified date range (incidents per day)
        $incidentsPerDay = $this->countIncidentsPerDayForSystem($system_id, $startDate, $endDate);

        // Fill in all days in the date range with data (0 for days with no incidents)
        $errorData = [];
        for ($date = $startDate->copy(); $date->lte($endDate); $date->addDay()) {
            $dateLabel = $date->format('M j');
            $errorData[] = [
                'label' => $dateLabel,
                'value' => $incidentsPerDay[$dateLabel] ?? 0,
            ];
        }

        // Site-specific summary data
        $summary = [
            'site_name' => $system->name,
            'site_url' => $system->url,
            'site_status' => $system->is_online ? 'Online' : 'Offline',
            'site_uptime_30d' => $system->uptime_30d,
            'last_checked' => $system->last_checked_at,
            'errors_last_24h' => $system->errors_24h,
            'total_alerts' => $system->alerts->count(),
            'isp_name' => $system->isp ? $system->isp->name : 'Unknown',
            'isp_support_phone' => $system->isp ? $system->isp->support_phone : null,
            'isp_support_email' => $system->isp ? $system->isp->support_email : null,
            'isp_website' => $system->isp ? $system->isp->website : null,
            'isp_info_phone' => $system->isp ? $system->isp->info_phone : null,
            'isp_info_email' => $system->isp ? $system->isp->info_email : null,
            'isp_sales_phone' => $system->isp ? $system->isp->sales_phone : null,
            'isp_sales_email' => $system->isp ? $system->isp->sales_email : null,
            'response_time_avg' => $system->response_times ? round($system->averageResponseTime(), 2) : null,
            'consecutive_failures' => $system->consecutive_failures,
            'current_uptime' => $currentUptime,
            'latest_health' => $latestHealth ? [
                'cpu_usage' => $latestHealth->cpu_usage,
                'ram_usage' => $latestHealth->ram_usage,
                'disk_usage' => $latestHealth->disk_usage,
                'status' => $latestHealth->status,
                'timestamp' => $latestHealth->created_at,
                'failed_jobs' => $latestHealth->meta_data['failed_jobs'] ?? 0,
                'avg_response_time' => $latestHealth->meta_data['avg_response_time'] ?? null,
            ] : null,
        ];

        return Inertia::render('MonitoredSites/MonitoredSiteDashboard', [
            'systems' => [$system], // Keep as array for compatibility
            'allSystems' => $allSystems,
            'uptimeChartData' => $uptimeChartData,
            'emailData' => [], // Not site-specific
            'alerts' => $alerts,
            'errorData' => $errorData,
            'summary' => $summary,
            'healthLogs' => $healthLogs,
            'systemMetrics' => $systemMetrics,
            'dateRange' => [
                'start_date' => $startDate->format('Y-m-d'),
                'end_date' => $endDate->format('Y-m-d'),
            ],
        ]);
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
            if ($previousStatus === 'Up' && $status === 'Down') {
                $incidentCount++;
            }
            $previousStatus = $status;
        }

        return $incidentCount;
    }

    /**
     * Count downtime incidents for a specific system within a date range, grouped by day
     */
    private function countIncidentsPerDayForSystem(int $systemId, Carbon $startDate, Carbon $endDate): array
    {
        $statusLogs = DB::table('monitored_system_status_logs')
            ->where('monitored_system_id', $systemId)
            ->whereBetween('checked_at', [$startDate, $endDate])
            ->orderBy('checked_at')
            ->get(['checked_at', 'status']);

        $incidentsPerDay = [];
        $previousStatus = null;
        $previousDate = null;

        foreach ($statusLogs as $log) {
            $currentDate = Carbon::parse($log->checked_at)->format('M j');
            $currentStatus = $log->status;

            if (!isset($incidentsPerDay[$currentDate])) {
                $incidentsPerDay[$currentDate] = 0;
            }

            if ($previousStatus === 'Up' && $currentStatus === 'Down') {
                $incidentsPerDay[$currentDate]++;
            }

            $previousStatus = $currentStatus;
        }

        return $incidentsPerDay;
    }
    private function getUptimeChartData(): array
    {
        $endDate = Carbon::now()->endOfDay();
        $startDate = Carbon::now()->subDays(30)->startOfDay();

        // Calculate daily uptime from status logs
        $dailyUptime = DB::table('monitored_system_status_logs')
            ->select(DB::raw('DATE(checked_at) as date, 
                COUNT(*) as total_checks,
                SUM(CASE WHEN status = "Up" THEN 1 ELSE 0 END) as up_checks'))
            ->whereBetween('checked_at', [$startDate, $endDate])
            ->groupBy(DB::raw('DATE(checked_at)'))
            ->orderBy('date')
            ->get();

        // Create arrays for chart
        $labels = [];
        $data = [];

        // Fill in daily data - only use real data, no sample/fallback data
        for ($date = $startDate->copy(); $date->lte($endDate); $date->addDay()) {
            $dateStr = $date->format('Y-m-d');
            $labels[] = $date->format('M j'); // Format: "Oct 18"

            $dayData = $dailyUptime->firstWhere('date', $dateStr);
            if ($dayData && $dayData->total_checks > 0) {
                // Convert up_checks to integer in case it's a string
                $upChecks = (int) $dayData->up_checks;
                $totalChecks = (int) $dayData->total_checks;
                $uptimePercent = ($upChecks / $totalChecks) * 100;
                $data[] = round($uptimePercent, 2);
            } else {
                // No data for this day - show 0 baseline
                $data[] = 0;
            }
        }

        // Calculate min and max for chart scaling
        $validData = array_filter($data, function ($value) {
            return $value > 0;
        });

        $minUptime = !empty($validData) ? min($validData) : 0;
        $maxUptime = 100;

        // Adjust min for better visualization (add some padding)
        $minUptime = max(0, $minUptime - 2);

        return [
            'labels' => $labels,
            'datasets' => [
                [
                    'data' => $data,
                    'fill' => false,
                    'tension' => 0.3,
                    'pointRadius' => 4,
                    'borderColor' => 'rgba(21, 68, 210, 1)',
                    'pointBackgroundColor' => 'rgba(84, 182, 218, 1)',
                ]
            ],
            'minUptime' => $minUptime,
            'maxUptime' => $maxUptime
        ];
    }

    /**
     * Get site-specific uptime chart data for the specified date range
     * Uses time-based calculation for accuracy (not check-based)
     */
    private function getSiteUptimeChartData($systemId, Carbon $startDate, Carbon $endDate, Carbon $now = null): array
    {
        // Use provided $now or default to current time
        $now = $now ?? Carbon::now();

        // Fetch all logs for this system in the date range
        $allLogs = DB::table('monitored_system_status_logs')
            ->where('monitored_system_id', $systemId)
            ->whereBetween('checked_at', [$startDate, $endDate])
            ->orderBy('checked_at')
            ->get(['status', 'checked_at']);

        // DEBUG: Log fetched logs count
        \Log::info("Chart getSiteUptimeChartData fetched logs", [
            'systemId' => $systemId,
            'startDate' => $startDate->toDateTimeString(),
            'endDate' => $endDate->toDateTimeString(),
            'total_logs' => $allLogs->count(),
            'today_date' => $now->format('Y-m-d')
        ]);

        // Fetch previous status before the date range
        $previousLog = DB::table('monitored_system_status_logs')
            ->select('status', 'checked_at')
            ->where('monitored_system_id', $systemId)
            ->where('checked_at', '<', $startDate)
            ->orderBy('checked_at', 'desc')
            ->first();

        $previousStatus = $previousLog ? $previousLog->status : 'Down';
        $hasPriorState = (bool) $previousLog;

        // Pre-parse all timestamps once
        $parsedLogs = $allLogs->map(function ($log) {
            return [
                'status' => $log->status,
                'checked_at' => Carbon::parse($log->checked_at)
            ];
        })->values();

        // Create arrays for chart
        $labels = [];
        $data = [];

        // Calculate uptime for each day
        for ($date = $startDate->copy()->startOfDay(); $date->format('Y-m-d') <= $endDate->format('Y-m-d'); $date->addDay()) {
            $dateStr = $date->format('Y-m-d');
            $labels[] = $date->format('M j');

            $dayStart = $date->copy()->startOfDay();
            $isToday = $date->format('Y-m-d') === $now->format('Y-m-d');
            $dayEnd = $isToday ? $now->copy() : $date->copy()->endOfDay();
            $totalSeconds = $dayStart->diffInSeconds($dayEnd);

            // Filter logs for this specific day
            $dayLogs = $parsedLogs->filter(function ($log) use ($dayStart, $dayEnd) {
                return $log['checked_at']->gte($dayStart) && $log['checked_at']->lte($dayEnd);
            })->values();

            // DEBUG: Log filtering results
            if ($isToday) {
                \Log::info("Chart filtering today's logs", [
                    'dayStart' => $dayStart->toDateTimeString(),
                    'dayEnd' => $dayEnd->toDateTimeString(),
                    'total_parsed_logs' => $parsedLogs->count(),
                    'filtered_dayLogs' => $dayLogs->count(),
                    'first_log' => $parsedLogs->first() ? $parsedLogs->first()['checked_at']->toDateTimeString() : 'none',
                    'last_log' => $parsedLogs->last() ? $parsedLogs->last()['checked_at']->toDateTimeString() : 'none'
                ]);
            }

            $upSeconds = 0;
            $knownTotalSeconds = $totalSeconds;

            if ($dayLogs->isEmpty()) {
                // No logs for this day and no prior status means unknown data for this day.
                if (!$hasPriorState) {
                    $data[] = null;
                    continue;
                }

                // No logs for this day - use previous status
                if ($previousStatus === 'Up') {
                    $upSeconds = $totalSeconds;
                }
            } else {
                // Calculate initial period if first log is after day start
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

            // Calculate percentage for this day
            $uptimePercent = $knownTotalSeconds > 0 ? ($upSeconds / $knownTotalSeconds) * 100 : 0;
            $data[] = round($uptimePercent, 2);

            // DEBUG: Log today's calculation
            if ($isToday) {
                \Log::info("Chart Today Calculation", [
                    'date' => $dateStr,
                    'dayStart' => $dayStart->toDateTimeString(),
                    'dayEnd' => $dayEnd->toDateTimeString(),
                    'totalSeconds' => $totalSeconds,
                    'upSeconds' => $upSeconds,
                    'uptimePercent' => round($uptimePercent, 2),
                    'logs_count' => $dayLogs->count(),
                    'previousStatus' => $previousStatus
                ]);
            }
        }

        // Calculate min and max for chart scaling
        $validData = array_filter($data, function ($value) {
            return $value !== null;
        });

        $minUptime = !empty($validData) ? min($validData) : 0;
        $maxUptime = 100;

        // Adjust min for better visualization (add some padding)
        $minUptime = max(0, $minUptime - 2);

        return [
            'labels' => $labels,
            'datasets' => [
                [
                    'data' => $data,
                    'fill' => false,
                    'tension' => 0.3,
                    'pointRadius' => 4,
                    'borderColor' => 'rgba(21, 68, 210, 1)',
                    'pointBackgroundColor' => 'rgba(84, 182, 218, 1)',
                ]
            ],
            'minUptime' => $minUptime,
            'maxUptime' => $maxUptime
        ];
    }

    /**
     * Calculate current uptime for today for a specific system
     * Uses time-based calculation for accuracy (not check-based)
     */
    private function calculateSiteCurrentUptime(int $systemId, Carbon $now = null): float
    {
        // Use provided $now or default to current time
        $now = $now ?? Carbon::now();
        $today = $now->copy()->startOfDay();
        $totalSeconds = $today->diffInSeconds($now);

        if ($totalSeconds === 0) {
            return 0;
        }

        // Get all logs for this system from start of today to now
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
            // If system was up before today and had no logs, assume it stayed up
            if ($previousLog && $previousLog->status === 'Up') {
                $upSeconds = $totalSeconds; // Full uptime so far today
            }
            // Otherwise upSeconds stays 0 (down all day or no data yet)
        } else {
            // If first log is after today started, calculate initial period
            $firstLog = $logs->first();
            $firstCheckTime = Carbon::parse($firstLog->checked_at);

            if (!$previousLog) {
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

        // Calculate percentage
        $result = round(($upSeconds / $knownTotalSeconds) * 100, 2);

        // DEBUG: Log current uptime calculation
        \Log::info("Current Uptime Calculation", [
            'systemId' => $systemId,
            'today' => $today->toDateTimeString(),
            'now' => $now->toDateTimeString(),
            'totalSeconds' => $totalSeconds,
            'upSeconds' => $upSeconds,
            'result' => $result,
            'logs_count' => $logs->count(),
            'has_previous_log' => isset($previousLog) && $previousLog !== null
        ]);

        return $result;
    }

    /**
     * Display a listing of monitored sites.
     */
    public function index(Request $request)
    {
        $this->authorize('viewAny', MonitoredSystem::class);

        $sites = MonitoredSystem::withTrashed()
            ->with('isp')
            ->orderBy('name')
            ->get()
            ->transform(function ($site) {
                $site->errors_24h = $this->countIncidentsForSystem($site->id, now()->subDay(), now());
                return $site;
            });

        return Inertia::render('MonitoredSites/Index', [
            'sites' => $sites,
        ]);
    }

    /**
     * Show the form for creating a new monitored site.
     */
    public function create()
    {
        $this->authorize('create', MonitoredSystem::class);

        $isps = \App\Models\Isp::active()->orderBy('name')->get(['id', 'name', 'code']);

        return Inertia::render('MonitoredSites/Create', [
            'isps' => $isps,
        ]);
    }

    /**
     * Store a newly created monitored site in storage.
     */
    public function store(StoreMonitoredSiteRequest $request)
    {
        $this->authorize('create', MonitoredSystem::class);

        $validated = $request->validated();

        $site = MonitoredSystem::create([
            'name' => $validated['name'],
            'url' => $validated['url'],
            'type' => 'Website',
            'notes' => $validated['notes'] ?? null,
            'is_active' => $validated['is_active'] ?? true,
            'status' => 'Up',
            'is_online' => true,
            'consecutive_failures' => 0,
            'isp_id' => $validated['isp_id'],
            'env_type' => $validated['type'] ?? null,
            'enable_cron_monitoring' => true,
            'enable_beaconx_monitoring' => false,
        ]);

        // Generate API token for the new site
        $site->generateApiToken();

        return redirect()->route('monitored-sites.index')
            ->with('message', 'Monitored site created successfully.');
    }

    /**
     * Display the specified monitored site.
     */
    public function show($monitoredSite)
    {
        if (is_numeric($monitoredSite)) {
            $monitoredSite = MonitoredSystem::findOrFail($monitoredSite);
        }

        $this->authorize('view', $monitoredSite);

        $monitoredSite->load(['uptimeLogs' => function ($query) {
            $query->orderBy('created_at', 'desc')->limit(100);
        }, 'alerts' => function ($query) {
            $query->orderBy('created_at', 'desc')->limit(20);
        }, 'statusLogs' => function ($query) {
            $query->where('status', '!=', 'Up')
                ->where('created_at', '>=', now()->subDay())
                ->orderBy('created_at', 'desc');
        }, 'isp']);

        // Add errors count for last 24h (using incident counting)
        $monitoredSite->errors_24h = $this->countIncidentsForSystem($monitoredSite->id, now()->subDay(), now());

        return Inertia::render('MonitoredSites/Show', [
            'site' => $monitoredSite,
        ]);
    }

    /**
     * Show the form for editing the specified monitored site.
     */
    public function edit($monitoredSite)
    {
        if (is_numeric($monitoredSite)) {
            $monitoredSite = MonitoredSystem::findOrFail($monitoredSite);
        }

        $this->authorize('update', $monitoredSite);

        $isps = \App\Models\Isp::active()->orderBy('name')->get(['id', 'name', 'code']);

        return Inertia::render('MonitoredSites/Edit', [
            'site' => $monitoredSite,
            'isps' => $isps,
        ]);
    }

    /**
     * Update the specified monitored site in storage.
     */
    public function update(UpdateMonitoredSiteRequest $request, $monitoredSite)
    {
        // Handle route model binding manually if needed
        if (is_numeric($monitoredSite)) {
            $monitoredSite = MonitoredSystem::findOrFail($monitoredSite);
        }

        $this->authorize('update', $monitoredSite);

        $validated = $request->validated();

        $monitoredSite->update([
            'name' => $validated['name'],
            'url' => $validated['url'],
            'type' => 'Website',
            'notes' => $validated['notes'] ?? null,
            'is_active' => $validated['is_active'] ?? false,
            'isp_id' => $validated['isp_id'],
            'env_type' => $validated['type'] ?? null,
        ]);

        return redirect()->route('monitored-sites.index')
            ->with('message', 'Monitored site updated successfully.');
    }

    /**
     * Remove the specified monitored site from storage.
     */
    public function destroy($monitoredSite)
    {
        if (is_numeric($monitoredSite)) {
            $monitoredSite = MonitoredSystem::findOrFail($monitoredSite);
        }

        $this->authorize('delete', $monitoredSite);

        // Delete related records first
        $monitoredSite->uptimeLogs()->delete();
        $monitoredSite->alerts()->delete();

        // Delete the monitored site
        $monitoredSite->delete();

        return redirect()->route('monitored-sites.index')
            ->with('message', 'Monitored site deleted successfully.');
    }

    /**
     * Restore the specified soft deleted monitored site.
     */
    public function restore($monitoredSiteId)
    {
        $monitoredSite = MonitoredSystem::withTrashed()->findOrFail($monitoredSiteId);

        $this->authorize('restore', $monitoredSite);

        $monitoredSite->restore();

        return redirect()->route('monitored-sites.index')
            ->with('message', 'Monitored site restored successfully.');
    }

    /**
     * Permanently delete the specified monitored site.
     */
    public function forceDelete($monitoredSiteId)
    {
        $monitoredSite = MonitoredSystem::withTrashed()->findOrFail($monitoredSiteId);

        $this->authorize('forceDelete', $monitoredSite);

        // Force delete the monitored site (database will handle cascade deletions)
        $monitoredSite->forceDelete();

        return redirect()->route('monitored-sites.index')
            ->with('message', 'Monitored site permanently deleted successfully.');
    }

    /**
     * Toggle the active status of a monitored site.
     */
    public function toggleActive($monitoredSite)
    {
        if (is_numeric($monitoredSite)) {
            $monitoredSite = MonitoredSystem::findOrFail($monitoredSite);
        }

        $this->authorize('toggleActive', $monitoredSite);

        $monitoredSite->update([
            'status' => 'Up',
            'is_active' => !$monitoredSite->is_active,
        ]);

        MonitoredSystemActiveLog::create([
            'system_id' => $monitoredSite->id,
            'changed_at' => now(),
            'is_active' => $monitoredSite->is_active,
        ]);

        $status = $monitoredSite->is_active ? 'activated' : 'deactivated';

        return back()->with('message', "Monitored site {$status} successfully.");
    }

    /**
     * Toggle the cron monitoring status of a monitored site.
     */
    public function toggleCronMonitoring($monitoredSite)
    {
        if (is_numeric($monitoredSite)) {
            $monitoredSite = MonitoredSystem::findOrFail($monitoredSite);
        }

        $this->authorize('update', $monitoredSite);

        $newCronStatus = !$monitoredSite->enable_cron_monitoring;

        $monitoredSite->update([
            'enable_cron_monitoring' => $newCronStatus,
            'enable_beaconx_monitoring' => $newCronStatus ? false : $monitoredSite->enable_beaconx_monitoring,
        ]);

        $status = $newCronStatus ? 'enabled' : 'disabled';
        $message = "Cron monitoring {$status} for monitored site successfully.";
        if ($newCronStatus) {
            $message .= " BeaconX monitoring has been disabled.";
        }

        return back()->with('message', $message);
    }

    /**
     * Toggle the BeaconX monitoring status of a monitored site.
     */
    public function toggleBeaconXMonitoring($monitoredSite)
    {
        if (is_numeric($monitoredSite)) {
            $monitoredSite = MonitoredSystem::findOrFail($monitoredSite);
        }

        $this->authorize('update', $monitoredSite);

        $newBeaconStatus = !$monitoredSite->enable_beaconx_monitoring;

        $monitoredSite->update([
            'enable_beaconx_monitoring' => $newBeaconStatus,
            'enable_cron_monitoring' => $newBeaconStatus ? false : $monitoredSite->enable_cron_monitoring,
        ]);

        $status = $newBeaconStatus ? 'enabled' : 'disabled';
        $message = "BeaconX monitoring {$status} for monitored site successfully.";
        if ($newBeaconStatus) {
            $message .= " Cron monitoring has been disabled.";
        }

        return back()->with('message', $message);
    }

    /**
     * Regenerate the API token for a monitored site.
     */
    public function regenerateApiToken($id)
    {
        try {
            $monitoredSite = MonitoredSystem::findOrFail($id);

            $this->authorize('update', $monitoredSite);

            $newToken = $monitoredSite->generateApiToken();

            return redirect()->route('monitored-sites.edit', $monitoredSite->id)->with('message', "API token regenerated successfully for monitored site. New token: {$newToken}");
        } catch (\Exception $e) {
            return redirect()->route('monitored-sites.edit', $id)->with('error', 'Failed to regenerate API token: ' . $e->getMessage());
        }
    }

    /**
     * Export monitored sites to CSV.
     */
    public function export(Request $request)
    {
        if (!auth()->user()->hasPermissionTo('export monitored systems')) {
            abort(403);
        }

        $search = $request->get('search');

        $query = MonitoredSystem::query()
            ->with('isp')
            ->when($search, function ($query, $search) {
                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('url', 'like', "%{$search}%")
                    ->orWhere('notes', 'like', "%{$search}%");
            })
            ->orderBy('name');

        $sites = $query->get()->transform(function ($site) {
            $site->errors_24h = $this->countIncidentsForSystem($site->id, now()->subDay(), now());
            return $site;
        });

        $filename = 'monitored_sites_export_' . now()->format('Y_m_d_H_i_s') . '.csv';

        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ];

        $callback = function () use ($sites) {
            $file = fopen('php://output', 'w');

            // CSV headers
            fputcsv($file, [
                'ID',
                'Name',
                'URL',
                'Type',
                'Status',
                'Active',
                'Online',
                'Uptime (30d)',
                'Errors (24h)',
                'Notes',
                'Last Checked',
                'Last Downtime',
                'Consecutive Failures',
                'Average Response Time (ms)',
                'Created At'
            ]);

            foreach ($sites as $site) {
                fputcsv($file, [
                    $site->id,
                    $site->name,
                    $site->url,
                    $site->type,
                    $site->status,
                    $site->is_active ? 'Yes' : 'No',
                    $site->is_online ? 'Yes' : 'No',
                    $site->uptime_30d ? number_format($site->uptime_30d, 2) . '%' : 'N/A',
                    $site->errors_24h ?? 0,
                    $site->notes,
                    $site->last_checked_at ? $site->last_checked_at->format('Y-m-d H:i:s') : 'Never',
                    $site->last_downtime_at ? $site->last_downtime_at->format('Y-m-d H:i:s') : 'Never',
                    $site->consecutive_failures,
                    $site->response_times ? number_format($site->averageResponseTime(), 2) : 'N/A',
                    $site->created_at->format('Y-m-d H:i:s'),
                ]);
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Format bytes to human-readable format.
     */
    private function formatBytes($bytes, $precision = 2)
    {
        if ($bytes === 0) return '0 B';

        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);

        $bytes /= pow(1024, $pow);

        return round($bytes, $precision) . ' ' . $units[$pow];
    }
}
