<?php

declare(strict_types=1);

namespace App\Services\MonitoredSystemServices;

use App\Models\HealthLog;
use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemCronJob;
use App\Services\Packages\PackageInventoryService;
use App\Services\Packages\VulnerablePackageService;
use App\Services\Security\SecurityPanelService;
use App\Services\ServerSpecService;
use App\Services\SystemServices\TimezoneService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Inertia\Inertia;

/**
 * Builds the dashboard props of a single system's page (MonitoredSites/Show):
 * summary, uptime and incident charts, and sampled BeaconX health metrics.
 */
class SiteDashboardService
{
    private const HEALTH_LOG_WINDOW_HOURS = 24;

    private const HEALTH_LOG_LIMIT = 120;

    public function __construct(
        private readonly IncidentCountingService $incidentCounting,
        private readonly DashboardAnalyticsService $analytics,
        private readonly VulnerablePackageService $vulnerablePackages,
        private readonly SecurityPanelService $security,
        private readonly SiteResourceService $resources,
        private readonly ServerSpecService $specs,
        private readonly AgentHealthService $agentHealth,
        private readonly PackageInventoryService $packageInventory,
        private readonly CronJobHistoryService $cronHistory,
    ) {}

    /**
     * Every prop except the system itself is a closure, so a partial reload (e.g. the
     * 30-second refresh) only computes the props it asks for. The charts and the health
     * history are the slowest, so they load in follow-up requests once the page shows.
     *
     * @return array<string, mixed>
     */
    public function props(int $systemId, Carbon $startDate, Carbon $endDate, Carbon $now, int $resourceDays = SiteResourceService::DEFAULT_WINDOW): array
    {
        // Loaded up front: most props need it, and a missing system must 404.
        $system = $this->system($systemId, $now);

        // Shared by the summary and the system metrics; loaded at most once per request.
        $latestHealth = null;
        $latestHealthLoaded = false;
        $loadLatestHealth = function () use (&$latestHealth, &$latestHealthLoaded, $system): ?HealthLog {
            if (! $latestHealthLoaded) {
                $latestHealth = $system->healthLogs()->latest()->first();
                $latestHealthLoaded = true;
            }

            return $latestHealth;
        };

        return [
            'systems' => fn () => [$system], // Keep as array for compatibility
            // The site switcher only shows each system's name and status.
            'allSystems' => fn () => MonitoredSystem::orderBy('name')->get(['id', 'name', 'is_online']),
            // $now keeps the chart and the current uptime on the same timestamp.
            'uptimeChartData' => Inertia::defer(fn () => $this->analytics->getSiteUptimeChartData($systemId, $startDate, $endDate, $now), 'charts'),
            'errorData' => Inertia::defer(fn () => $this->incidentsPerDay($systemId, $startDate, $endDate), 'charts'),
            'summary' => fn () => $this->summary($system, $loadLatestHealth(), $this->analytics->calculateSiteCurrentUptime($systemId, $now)),
            'healthLogs' => Inertia::defer(fn () => $this->sampledHealthLogs($system, $now), 'health'),
            'systemMetrics' => function () use ($loadLatestHealth, $system): ?array {
                $latestHealth = $loadLatestHealth();

                return $latestHealth ? $this->buildHealthMetrics($latestHealth, $system) : null;
            },
            'cronJobs' => fn (): array => $this->cronJobs($system, $now),
            'osUpdates' => fn (): array => $this->osUpdates($system),
            // The Agent tab: reporting cadence, version, rejected reports and silences.
            'agentHealth' => Inertia::defer(fn (): array => $this->agentHealth->forSystem(
                $system,
                $now,
                (bool) request()->user()?->can('update', $system),
            ), 'agent'),
            // The Resources tab's history; deferred, and reloaded alone when its window changes.
            'siteResources' => Inertia::defer(fn (): array => $this->resources->forSystem($system, $now, $resourceDays), 'resources'),
            'packageAdvisories' => fn (): ?array => $this->packageAdvisories($system),
            // Every installed Composer and npm version and the last month's changes, for the Packages tab.
            'packageInventory' => Inertia::defer(fn (): array => $this->packageInventory->forSystem($system, $now), 'packages'),
            // Open security findings of the site and of its server.
            'securityFindings' => fn (): array => $this->security->forSite($system),
            'dateRange' => [
                'start_date' => $startDate->format('Y-m-d'),
                'end_date' => $endDate->format('Y-m-d'),
            ],
        ];
    }

    /**
     * The cron jobs the system's BeaconX agent reports, by name. A job missing
     * from the latest beacon (removed from the crontab, or its status file
     * deleted) is marked, since its row only shows how it last looked.
     *
     * @return list<array<string, mixed>>
     */
    private function cronJobs(MonitoredSystem $system, Carbon $now): array
    {
        $history = $this->cronHistory->forSystem($system, $now);

        return $system->cronJobs()->orderBy('name')->get()
            ->map(fn (MonitoredSystemCronJob $job): array => [
                'id' => $job->id,
                'name' => $job->name,
                // Settings people give the job (CronJobSettingsController)
                'display_name' => $job->display_name,
                'owner' => $job->owner,
                'criticality' => $job->criticality,
                'notify_on_success' => (bool) $job->notify_on_success,
                'must_succeed_within_hours' => $job->must_succeed_within_hours,
                'max_run_minutes' => $job->max_run_minutes,
                'muted' => (bool) $job->muted,
                'status' => $job->status,
                'problem' => $job->problem(),
                'started_at' => $job->started_at?->toIso8601String(),
                'finished_at' => $job->finished_at?->toIso8601String(),
                'duration_ms' => $job->duration_ms,
                'exit_code' => $job->exit_code,
                'last_success_at' => $job->last_success_at?->toIso8601String(),
                'schedule' => $job->schedule,
                'overdue' => $job->overdue,
                'hostname' => $job->hostname,
                'last_reported_at' => $job->last_reported_at->toIso8601String(),
                'still_reported' => $system->last_beacon_at === null
                    || $job->last_reported_at->greaterThanOrEqualTo($system->last_beacon_at),
                // Recorded runs per day and success rates; null before any run is recorded.
                'history' => $history[$job->name] ?? null,
            ])
            ->all();
    }

    /**
     * The system's vulnerable packages, worst first, or null when its agent has never
     * reported packages (before BeaconX 9.3).
     *
     * @return array{reported_at: string, installed: int, vulnerable: list<array<string, mixed>>}|null
     */
    private function packageAdvisories(MonitoredSystem $system): ?array
    {
        if ($system->packages_reported_at === null) {
            return null;
        }

        return [
            'reported_at' => $system->packages_reported_at->toIso8601String(),
            'installed' => $system->packages()->installed()->count(),
            'vulnerable' => $this->vulnerablePackages->forSystems([$system->id])[$system->id] ?? [],
        ];
    }

    /**
     * The host's pending OS updates for the Resources tab: its server's when it
     * has one (any of the server's sites may have reported them), else its own.
     *
     * @return array{server: ?array{id: int, name: string}, updates: ?array<string, mixed>}
     */
    private function osUpdates(MonitoredSystem $system): array
    {
        $server = $system->server;

        return [
            'server' => $server === null ? null : ['id' => $server->id, 'name' => $server->name],
            'updates' => $server === null
                ? ($this->specs->reportedOsUpdatesForSystems([$system->id])[$system->id] ?? null)
                : $this->specs->reportedOsUpdates($server),
        ];
    }

    /** The system with its ISP, latest alerts and incident counts. */
    private function system(int $systemId, Carbon $now): MonitoredSystem
    {
        $system = MonitoredSystem::with(['isp', 'alerts' => function ($query) {
            $query->latest()->take(10);
        }])
            ->findOrFail($systemId);

        $system->last_checked = $system->last_checked_at
            ? Carbon::parse($system->last_checked_at)->format(TimezoneService::DISPLAY_DATETIME)
            : 'Never';

        // Incident counts for this system only.
        $outages = $this->incidentCounting->countOutagesForSystemsBulk([$systemId], $now->copy()->subDay(), $now);

        $system->errors_24h = $outages[$systemId]['total'] ?? 0;
        $system->errors_24h_http = $outages[$systemId]['http'] ?? 0;
        $system->errors_24h_beacon = $outages[$systemId]['beacon'] ?? 0;

        $missedBeacons = $this->incidentCounting->countMissedBeaconsForSystemsBulk([$systemId], $now->copy()->subDays(30), $now);
        $system->missed_beacons_30d = $missedBeacons[$systemId] ?? 0;

        // For the site header's outage line and Acknowledge button.
        return $system->withOutageAcknowledgement();
    }

    /**
     * Health logs evenly sampled across the last 24 hours, newest first: the ids are
     * picked first and only those rows loaded (each carries a large JSON payload).
     *
     * @return Collection<int, array{id: int, cpu_usage: float, ram_usage: float, disk_usage: float, status: string, timestamp: string, metrics: array<mixed>|null}>
     */
    private function sampledHealthLogs(MonitoredSystem $system, Carbon $now): Collection
    {
        $idsInWindow = $system->healthLogs()
            ->where('created_at', '>=', $now->copy()->subHours(self::HEALTH_LOG_WINDOW_HOURS))
            ->orderBy('created_at', 'asc')
            ->orderBy('id', 'asc')
            ->pluck('id');

        return HealthLog::whereKey($this->sampleEvenly($idsInWindow, self::HEALTH_LOG_LIMIT)->all())
            ->with('agentSnapshot')
            ->orderBy('created_at', 'asc')
            ->orderBy('id', 'asc')
            ->get()
            ->reverse()
            ->values()
            ->map(fn (HealthLog $log) => [
                'id' => $log->id,
                'cpu_usage' => $log->cpu_usage,
                'ram_usage' => $log->ram_usage,
                'disk_usage' => $log->disk_usage,
                'status' => $log->status,
                'timestamp' => $log->created_at->format('H:i'),
                'metrics' => $this->buildHealthMetrics($log, $system),
            ]);
    }

    /**
     * Incidents per day across the range, with 0 for days without any.
     *
     * @return list<array{label: string, value: int}>
     */
    private function incidentsPerDay(int $systemId, Carbon $startDate, Carbon $endDate): array
    {
        $incidentsPerDay = $this->incidentCounting->countOutagesPerDayForSystem($systemId, $startDate, $endDate);

        $errorData = [];
        for ($date = $startDate->copy(); $date->lte($endDate); $date->addDay()) {
            $dateLabel = $date->format('M j');
            $errorData[] = [
                'label' => $dateLabel,
                'value' => $incidentsPerDay[$dateLabel] ?? 0,
            ];
        }

        return $errorData;
    }

    /**
     * The site summary cards.
     *
     * @return array<string, mixed>
     */
    private function summary(MonitoredSystem $system, ?HealthLog $latestHealth, ?float $currentUptime): array
    {
        return [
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
            // The latest health values are past the silence threshold, so they may be out of date.
            'beacon_silent' => $system->isBeaconSilent(
                (int) app_config('beacon_silence_threshold_minutes', MonitoredSystem::DEFAULT_BEACON_SILENCE_THRESHOLD_MINUTES),
            ),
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
    }

    /** The database/cache/sessions/logs metrics payload for a single health log entry. */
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

    /** Agent payloads may report sizes as numeric strings. */
    private function formatBytes(int|float|string $bytes, int $precision = 2): string
    {
        $bytes = (float) $bytes;

        if ($bytes === 0.0) {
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
    private function sampleEvenly(Collection $items, int $limit): Collection
    {
        $total = $items->count();

        if ($total <= $limit) {
            return $items;
        }

        $step = $total / $limit;

        return collect(range(0, $limit - 1))
            ->map(fn ($i) => $items[(int) floor($i * $step)]);
    }
}
