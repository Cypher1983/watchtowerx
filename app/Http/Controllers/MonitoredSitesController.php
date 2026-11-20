<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreMonitoredSiteRequest;
use App\Http\Requests\UpdateMonitoredSiteRequest;
use App\Models\Error;
use App\Models\HealthLog;
use App\Models\Isp;
use App\Models\MonitoredSystem;
use App\Models\TelegramConfig;
use App\Services\AlertContactService;
use App\Services\MonitoredSystemServices\DashboardAnalyticsService;
use App\Services\MonitoredSystemServices\IncidentCountingService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class MonitoredSitesController extends Controller
{
    /** Latest status checks listed on the site page. */
    private const RECENT_CHECKS_SHOWN = 10;

    private const HEALTH_LOG_WINDOW_HOURS = 24;

    private const HEALTH_LOG_LIMIT = 120;

    public function __construct(
        private readonly IncidentCountingService $incidentCounting,
        private readonly DashboardAnalyticsService $analytics,
        private readonly AlertContactService $contactService,
    ) {}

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
        // Get all monitored systems for the dropdown (bulk-load outages to avoid N+1)
        $allSystems = MonitoredSystem::with('isp')->orderBy('name')->get();
        $dashboardStart = $now->copy()->subDay();
        $outagesBySystem = $this->incidentCounting->countOutagesForSystemsBulk(
            $allSystems->pluck('id')->all(),
            $dashboardStart,
            $now
        );

        $system->errors_24h = $outagesBySystem[$system_id]['total'] ?? 0;
        $system->errors_24h_http = $outagesBySystem[$system_id]['http'] ?? 0;
        $system->errors_24h_beacon = $outagesBySystem[$system_id]['beacon'] ?? 0;

        $missedBeaconsBySystem = $this->incidentCounting->countMissedBeaconsForSystemsBulk(
            $allSystems->pluck('id')->all(),
            $now->copy()->subDays(30),
            $now
        );
        $system->missed_beacons_30d = $missedBeaconsBySystem[$system_id] ?? 0;

        $allSystems = $allSystems->map(function ($t) use ($outagesBySystem) {
            $t->last_checked = $t->last_checked_at
                ? Carbon::parse($t->last_checked_at)->format('d M Y H:i')
                : 'Never';
            $t->status_logs_count_24h = $outagesBySystem[$t->id]['total'] ?? 0;

            return $t;
        });

        // Get site-specific uptime data for the specified date range
        // Pass $now to ensure chart and current uptime use the same timestamp
        $uptimeChartData = $this->analytics->getSiteUptimeChartData($system_id, $startDate, $endDate, $now);

        // Calculate current uptime for today using the same $now timestamp
        $currentUptime = $this->analytics->calculateSiteCurrentUptime($system_id, $now);

        // Get site-specific alerts and telegram activities
        $alerts = $system->alerts;

        // Get health logs for the system, evenly sampled across the last 24 hours
        $healthLogsInWindow = $system->healthLogs()
            ->where('created_at', '>=', $now->copy()->subHours(self::HEALTH_LOG_WINDOW_HOURS))
            ->orderBy('created_at', 'asc')
            ->with('agentSnapshot')
            ->get();

        $healthLogs = $this->sampleHealthLogs($healthLogsInWindow, self::HEALTH_LOG_LIMIT)
            ->reverse()
            ->values()
            ->map(function ($log) use ($system) {
                return [
                    'id' => $log->id,
                    'cpu_usage' => $log->cpu_usage,
                    'ram_usage' => $log->ram_usage,
                    'disk_usage' => $log->disk_usage,
                    'status' => $log->status,
                    'timestamp' => $log->created_at->format('H:i'),
                    'metrics' => $this->buildHealthMetrics($log, $system),
                ];
            });

        // Get latest health metrics for summary
        $latestHealth = $system->healthLogs()
            ->latest()
            ->first();

        // Process log files and database metrics from meta_data
        $systemMetrics = $latestHealth ? $this->buildHealthMetrics($latestHealth, $system) : null;

        // Get site-specific error data for the specified date range (incidents per day)
        $incidentsPerDay = $this->incidentCounting->countOutagesPerDayForSystem($system_id, $startDate, $endDate);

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
            'is_beacon_only' => $system->is_beacon_only,
            'missed_beacons_30d' => $system->missed_beacons_30d,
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
     * Display a listing of monitored sites.
     */
    public function index(Request $request)
    {
        $this->authorize('viewAny', MonitoredSystem::class);

        $allSites = MonitoredSystem::withTrashed()->with('isp')->get();
        $outagesBySystem = $this->incidentCounting->countOutagesForSystemsBulk(
            $allSites->pluck('id')->all(),
            now()->subDay(),
            now()
        );
        $missedBeaconsBySystem = $this->incidentCounting->countMissedBeaconsForSystemsBulk(
            $allSites->pluck('id')->all(),
            now()->subDays(30),
            now()
        );

        $sites = $allSites->transform(function ($site) use ($outagesBySystem, $missedBeaconsBySystem) {
            $site->errors_24h = $outagesBySystem[$site->id]['total'] ?? 0;
            $site->errors_24h_http = $outagesBySystem[$site->id]['http'] ?? 0;
            $site->errors_24h_beacon = $outagesBySystem[$site->id]['beacon'] ?? 0;
            $site->missed_beacons_30d = $missedBeaconsBySystem[$site->id] ?? 0;

            return $site;
        })
            ->sort(function ($a, $b) {
                if ($a->errors_24h === $b->errors_24h) {
                    return strcmp($a->name, $b->name);
                }

                return $b->errors_24h <=> $a->errors_24h;
            })
            ->values();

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

        $isps = Isp::active()->orderBy('name')->get(['id', 'name', 'code']);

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

        $thresholds = isset($validated['resource_alert_thresholds'])
            ? array_values(array_unique($validated['resource_alert_thresholds']))
            : null;

        if ($thresholds !== null) {
            sort($thresholds);
        }

        [$site, $token] = DB::transaction(function () use ($validated, $thresholds) {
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
                'verify_ssl' => $validated['verify_ssl'] ?? true,
                'http_checks_enabled' => $validated['http_checks_enabled'] ?? true,
                'enable_beaconx_monitoring' => $validated['enable_beaconx_monitoring'] ?? false,
                'beacon_alerts_enabled' => $validated['beacon_alerts_enabled'] ?? true,
                'db_type' => $validated['db_type'] ?? null,
                'resource_alert_thresholds' => $thresholds,
                'beacon_silence_threshold_minutes' => $validated['beacon_silence_threshold_minutes'] ?? null,
            ]);

            return [$site, $site->generateApiToken()];
        });

        // Tokens are stored hashed: show a beacon system's token once now, as after
        // regeneration, or it could only be recovered by regenerating it.
        if ($site->enable_beaconx_monitoring && $request->user()->can('regenerateApiToken', $site)) {
            return redirect()->route('monitored-sites.edit', $site)
                ->with('newApiToken', $token)
                ->with('message', 'Monitored site created. Copy the beacon token now — it will not be shown again.');
        }

        return redirect()->route('monitored-sites.index')
            ->with('message', 'Monitored site created successfully.');
    }

    /**
     * Display the specified monitored site.
     */
    public function show(MonitoredSystem $monitoredSite)
    {
        $this->authorize('view', $monitoredSite);

        $monitoredSite->load(['alerts' => function ($query) {
            $query->orderBy('created_at', 'desc')->limit(20);
        }, 'statusLogs' => function ($query) {
            $query->latest('checked_at')->limit(self::RECENT_CHECKS_SHOWN);
        }, 'isp']);

        $counts = $this->incidentCounting->countOutagesForSystemsBulk([$monitoredSite->id], now()->subDay(), now());
        $monitoredSite->errors_24h = $counts[$monitoredSite->id]['total'] ?? 0;
        $monitoredSite->errors_24h_http = $counts[$monitoredSite->id]['http'] ?? 0;
        $monitoredSite->errors_24h_beacon = $counts[$monitoredSite->id]['beacon'] ?? 0;

        $missedBeacons = $this->incidentCounting->countMissedBeaconsForSystemsBulk([$monitoredSite->id], now()->subDays(30), now());
        $monitoredSite->missed_beacons_30d = $missedBeacons[$monitoredSite->id] ?? 0;

        return Inertia::render('MonitoredSites/Show', [
            'site' => $monitoredSite,
        ]);
    }

    /**
     * Show the form for editing the specified monitored site.
     */
    public function edit(MonitoredSystem $monitoredSite)
    {
        $this->authorize('update', $monitoredSite);

        $isps = Isp::active()->orderBy('name')->get(['id', 'name', 'code']);
        $telegramConfigs = TelegramConfig::active()->orderBy('name')->get(['id', 'name', 'description']);

        $missedBeacons = $this->incidentCounting->countMissedBeaconsForSystemsBulk([$monitoredSite->id], now()->subDays(30), now());
        $monitoredSite->missed_beacons_30d = $missedBeacons[$monitoredSite->id] ?? 0;

        return Inertia::render('MonitoredSites/Edit', [
            'site' => $monitoredSite,
            'isps' => $isps,
            'siteContacts' => $this->contactService->getContactsForSystem($monitoredSite),
            'telegramConfigs' => $telegramConfigs,
            'canRegenerateApiToken' => request()->user()->can('regenerateApiToken', $monitoredSite),
            // Tokens are stored hashed: the plaintext exists only in the response right
            // after regeneration, and only for users allowed to rotate it.
            'apiToken' => request()->user()->can('regenerateApiToken', $monitoredSite) ? session('newApiToken') : null,
            'observedBeaconIntervalSeconds' => $monitoredSite->observedBeaconIntervalSeconds(),
            'globalBeaconSilenceThresholdMinutes' => (int) app_config('beacon_silence_threshold_minutes', MonitoredSystem::DEFAULT_BEACON_SILENCE_THRESHOLD_MINUTES),
        ]);
    }

    /**
     * Update the specified monitored site in storage.
     */
    public function update(UpdateMonitoredSiteRequest $request, MonitoredSystem $monitoredSite)
    {
        $this->authorize('update', $monitoredSite);

        $validated = $request->validated();

        $thresholds = isset($validated['resource_alert_thresholds'])
            ? array_values(array_unique($validated['resource_alert_thresholds']))
            : null;

        if ($thresholds !== null) {
            sort($thresholds);
        }

        DB::transaction(function () use ($monitoredSite, $validated, $thresholds) {
            $monitoredSite->update([
                'name' => $validated['name'],
                'url' => $validated['url'],
                'type' => 'Website',
                'notes' => $validated['notes'] ?? null,
                'isp_id' => $validated['isp_id'],
                'env_type' => $validated['type'] ?? null,
                'verify_ssl' => $validated['verify_ssl'] ?? true,
                'enable_beaconx_monitoring' => $validated['enable_beaconx_monitoring'] ?? false,
                'http_checks_enabled' => $validated['http_checks_enabled'] ?? true,
                'beacon_alerts_enabled' => $validated['beacon_alerts_enabled'] ?? true,
                'resource_alert_thresholds' => $thresholds,
                'db_type' => $validated['db_type'] ?? null,
                'beacon_silence_threshold_minutes' => $validated['beacon_silence_threshold_minutes'] ?? null,
                'telegram_config_id' => $validated['telegram_config_id'] ?? null,
                'maintenance_starts_at' => $this->toAppTime($validated['maintenance_starts_at'] ?? null),
                'maintenance_ends_at' => $this->toAppTime($validated['maintenance_ends_at'] ?? null),
                'maintenance_suppress_alerts' => $validated['maintenance_suppress_alerts'] ?? true,
                'maintenance_suppress_status_flips' => $validated['maintenance_suppress_status_flips'] ?? false,
            ]);

            // Activation goes through setActive() so state resets and the activity log match toggleActive().
            $monitoredSite->setActive((bool) ($validated['is_active'] ?? false));
        });

        return redirect()->route('monitored-sites.index')
            ->with('message', 'Monitored site updated successfully.');
    }

    /**
     * Remove the specified monitored site from storage.
     */
    public function destroy(MonitoredSystem $monitoredSite)
    {
        $this->authorize('delete', $monitoredSite);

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

        $history = $monitoredSite->historyCounts();

        if ($history !== []) {
            $summary = collect($history)
                ->map(fn (int $count, string $label) => number_format($count).' '.$label)
                ->implode(', ');

            return back()->withErrors([
                'force_delete' => "\"{$monitoredSite->name}\" cannot be permanently deleted because it has monitoring history ({$summary}). It remains soft-deleted and can be restored.",
            ]);
        }

        $monitoredSite->forceDelete();

        return redirect()->route('monitored-sites.index')
            ->with('message', 'Monitored site permanently deleted successfully.');
    }

    /**
     * Toggle the active status of a monitored site.
     */
    public function toggleActive(MonitoredSystem $monitoredSite)
    {
        $this->authorize('toggleActive', $monitoredSite);

        $newState = ! $monitoredSite->is_active;

        DB::transaction(fn () => $monitoredSite->setActive($newState));

        $status = $newState ? 'activated' : 'deactivated';

        return back()->with('message', "Monitored site {$status} successfully.");
    }

    /**
     * Toggle scheduled HTTP checks. Independent of BeaconX: a system can run both,
     * and its overall status combines the two signals.
     */
    public function toggleHttpChecks(MonitoredSystem $monitoredSite): RedirectResponse
    {
        $this->authorize('update', $monitoredSite);

        $enabled = ! $monitoredSite->http_checks_enabled;
        $monitoredSite->update(['http_checks_enabled' => $enabled]);

        return back()->with('message', 'HTTP checks '.($enabled ? 'enabled' : 'disabled').' for monitored site successfully.');
    }

    /**
     * Toggle the BeaconX monitoring status of a monitored site.
     */
    public function toggleBeaconXMonitoring(MonitoredSystem $monitoredSite): RedirectResponse
    {
        $this->authorize('update', $monitoredSite);

        $enabled = ! $monitoredSite->enable_beaconx_monitoring;
        $monitoredSite->update(['enable_beaconx_monitoring' => $enabled]);

        return back()->with('message', 'BeaconX monitoring '.($enabled ? 'enabled' : 'disabled').' for monitored site successfully.');
    }

    /**
     * Regenerate the API token for a monitored site.
     */
    public function regenerateApiToken(MonitoredSystem $monitoredSite)
    {
        $this->authorize('regenerateApiToken', $monitoredSite);

        $newToken = $monitoredSite->generateApiToken();

        return redirect()->route('monitored-sites.edit', $monitoredSite->id)
            ->with('newApiToken', $newToken)
            ->with('message', 'API token regenerated. Copy it now — it will not be shown again.');
    }

    /**
     * Export monitored sites to CSV.
     */
    public function export(Request $request)
    {
        $this->authorize('export', MonitoredSystem::class);

        $search = $request->get('search');

        $query = MonitoredSystem::query()
            ->with('isp')
            ->when($search, function ($query, $search) {
                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('url', 'like', "%{$search}%")
                    ->orWhere('notes', 'like', "%{$search}%");
            })
            ->orderBy('name');

        $exportSites = $query->get();
        $exportOutages = $this->incidentCounting->countOutagesForSystemsBulk(
            $exportSites->pluck('id')->all(),
            now()->subDay(),
            now()
        );
        $exportMissedBeacons = $this->incidentCounting->countMissedBeaconsForSystemsBulk(
            $exportSites->pluck('id')->all(),
            now()->subDays(30),
            now()
        );
        $sites = $exportSites->transform(function ($site) use ($exportOutages, $exportMissedBeacons) {
            $site->errors_24h = $exportOutages[$site->id]['total'] ?? 0;
            $site->errors_24h_http = $exportOutages[$site->id]['http'] ?? 0;
            $site->errors_24h_beacon = $exportOutages[$site->id]['beacon'] ?? 0;
            $site->missed_beacons_30d = $exportMissedBeacons[$site->id] ?? 0;

            return $site;
        });

        $filename = 'monitored_sites_export_'.now()->format('Y_m_d_H_i_s').'.csv';

        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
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
                'Missed Beacons (30d)',
                'Errors (24h)',
                'HTTP Outages (24h)',
                'Beacon Silence (24h)',
                'Notes',
                'Last Checked',
                'Last Downtime',
                'Consecutive Failures',
                'Average Response Time (ms)',
                'Created At',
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
                    $site->uptime_30d ? number_format((float) $site->uptime_30d, 2).'%' : 'N/A',
                    $site->missed_beacons_30d ?? 0,
                    $site->errors_24h ?? 0,
                    $site->errors_24h_http ?? 0,
                    $site->errors_24h_beacon ?? 0,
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
    /**
     * Build the database/cache/sessions/logs metrics payload for a single health log entry.
     */
    private function buildHealthMetrics(HealthLog $healthLog, MonitoredSystem $system): ?array
    {
        if (! isset($healthLog->meta_data)) {
            return null;
        }

        $metaData = $healthLog->fullMetaData();

        $logs = $metaData['logs'] ?? [];
        $totalLogSize = array_sum($logs);

        $formattedLogs = [];
        foreach ($logs as $filename => $size) {
            $formattedLogs[] = [
                'filename' => $filename,
                'size' => $size,
                'size_formatted' => $this->formatBytes($size),
            ];
        }

        usort($formattedLogs, function ($a, $b) {
            return $b['size'] - $a['size'];
        });

        return [
            'logs' => $formattedLogs,
            'total_log_size' => $totalLogSize,
            'total_log_size_formatted' => $this->formatBytes($totalLogSize),
            'failed_jobs' => $metaData['failed_jobs'] ?? 0,
            'pending_jobs' => $metaData['pending_jobs'] ?? 0,
            'processed_jobs_today' => $metaData['processed_jobs_today'] ?? 0,
            'sessions' => $metaData['sessions'] ?? 0,
            'database' => isset($metaData['database'])
                ? array_merge($metaData['database'], [
                    'driver' => $metaData['database']['driver'] ?? $system->db_type ?? null,
                    'latency_ms' => isset($metaData['database']['latency_ms'])
                        ? round((float) $metaData['database']['latency_ms'], 2)
                        : null,
                ])
                : null,
            'cache' => isset($metaData['cache']) ? [
                'driver' => $metaData['cache']['driver'] ?? 'unknown',
                'size' => $metaData['cache']['size'] ?? 0,
                'hits' => $metaData['cache']['hits'] ?? 0,
                'misses' => $metaData['cache']['misses'] ?? 0,
            ] : null,
            'timestamp' => $metaData['timestamp'] ?? $healthLog->created_at,
        ];
    }

    private function formatBytes($bytes, $precision = 2)
    {
        if ($bytes === 0) {
            return '0 B';
        }

        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);

        $bytes /= pow(1024, $pow);

        return round($bytes, $precision).' '.$units[$pow];
    }

    /**
     * Evenly sample a chronologically-ordered collection down to at most $limit items,
     * preserving spread across the full range rather than truncating to the most recent.
     */
    private function sampleHealthLogs($logs, int $limit)
    {
        $total = $logs->count();

        if ($total <= $limit) {
            return $logs;
        }

        $step = $total / $limit;

        return collect(range(0, $limit - 1))
            ->map(fn ($i) => $logs[(int) floor($i * $step)]);
    }

    /**
     * The edit form sends maintenance times as instants with an offset ("…Z").
     * Datetime columns hold app-timezone wall time, so convert before storing;
     * formatting the instant as-is would drop the offset and shift the window.
     */
    private function toAppTime(?string $value): ?Carbon
    {
        return $value === null ? null : Carbon::parse($value)->setTimezone(config('app.timezone'));
    }
}
