<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\DashboardRangeRequest;
use App\Http\Requests\StoreMonitoredSiteRequest;
use App\Http\Requests\UpdateMonitoredSiteRequest;
use App\Models\AlertContact;
use App\Models\GitHubRepository;
use App\Models\Isp;
use App\Models\MonitoredSystem;
use App\Models\Server;
use App\Models\TelegramConfig;
use App\Services\AlertContactService;
use App\Services\MonitoredSystemServices\DailyStatusService;
use App\Services\MonitoredSystemServices\IncidentCountingService;
use App\Services\MonitoredSystemServices\IspOutageEmailService;
use App\Services\MonitoredSystemServices\MaintenanceScheduleService;
use App\Services\MonitoredSystemServices\OutageAcknowledgementService;
use App\Services\MonitoredSystemServices\SiteDashboardService;
use App\Services\MonitoredSystemServices\UrlMonitorService;
use App\Services\Resolv\OutageTicketHistoryService;
use App\Services\Resolv\ResolvOutageService;
use App\Services\SystemServices\CsvExporter;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MonitoredSitesController extends Controller
{
    /** Latest status checks listed on the site page. */
    private const RECENT_CHECKS_SHOWN = 10;

    /** Sites list order: what needs attention first (as on the Overview). */
    private const RANK_DOWN = 0;

    private const RANK_PENDING = 1;

    private const RANK_HEALTHY = 2;

    private const RANK_PAUSED = 3;

    private const RANK_DELETED = 4;

    /** Days in each site's status strip on the Sites list. */
    private const STRIP_DAYS = 30;

    public function __construct(
        private readonly IncidentCountingService $incidentCounting,
        private readonly SiteDashboardService $siteDashboard,
        private readonly AlertContactService $contactService,
        private readonly DailyStatusService $dailyStatus,
        private readonly UrlMonitorService $urlMonitor,
        private readonly OutageTicketHistoryService $outageTickets,
        private readonly MaintenanceScheduleService $maintenanceSchedules,
        private readonly ResolvOutageService $resolvOutages,
        private readonly IspOutageEmailService $ispOutageEmail,
    ) {}

    /**
     * The old site dashboard URL, still linked from mail and bookmarks: the
     * site page now holds the dashboard, so send it there with its range.
     */
    public function dashboard(DashboardRangeRequest $request, int $system_id): RedirectResponse
    {
        return redirect()->route('monitored-sites.show', [
            'monitoredSite' => $system_id,
            ...array_filter($request->only(['start_date', 'end_date'])),
        ]);
    }

    /**
     * Display a listing of monitored sites.
     */
    public function index(Request $request): Response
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
            // Down first, then agent pending, healthy, paused and deleted; within each,
            // most incidents in 24h, then name. Incidents alone ranked a site that has
            // been down for days (no new transitions) among the healthy ones.
            ->sortBy(fn (MonitoredSystem $site) => [
                $this->listRank($site),
                -($outagesBySystem[$site->id]['total'] ?? 0),
                mb_strtolower($site->name),
            ])
            ->values();

        return Inertia::render('MonitoredSites/Index', [
            'sites' => $sites,
            // Status strips for sites that are not deleted, loaded once the list is on screen.
            'dailyStatus' => Inertia::defer(fn () => $this->dailyStatus->forSystems(
                $allSites->reject(fn (MonitoredSystem $site) => $site->trashed()),
                now()->subDays(self::STRIP_DAYS - 1),
                now(),
            )),
        ]);
    }

    private function listRank(MonitoredSystem $site): int
    {
        return match (true) {
            $site->trashed() => self::RANK_DELETED,
            ! $site->is_active => self::RANK_PAUSED,
            $site->is_online === false => self::RANK_DOWN,
            $site->isBeaconPending() => self::RANK_PENDING,
            default => self::RANK_HEALTHY,
        };
    }

    /**
     * The synced repositories a site can be linked to, archived ones last.
     *
     * @return Collection<int, GitHubRepository>
     */
    private function githubRepositoryOptions(): Collection
    {
        return GitHubRepository::query()
            ->orderBy('archived')
            ->orderBy('full_name')
            ->get(['id', 'full_name', 'archived']);
    }

    /**
     * Show the form for creating a new monitored site.
     */
    public function create(): Response
    {
        $this->authorize('create', MonitoredSystem::class);

        $isps = Isp::active()->orderBy('name')->get(['id', 'name', 'code']);

        return Inertia::render('MonitoredSites/Create', [
            'isps' => $isps,
            'servers' => Server::active()->orderBy('name')->get(['id', 'name']),
            'githubRepositories' => $this->githubRepositoryOptions(),
        ]);
    }

    /**
     * Store a newly created monitored site in storage.
     */
    public function store(StoreMonitoredSiteRequest $request): RedirectResponse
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
                'isp_cc_emails' => $validated['isp_cc_emails'] ?? null,
                'server_id' => $validated['server_id'] ?? null,
                'env_type' => $validated['type'] ?? null,
                'verify_ssl' => $validated['verify_ssl'] ?? true,
                'resolv_application_slug' => $validated['resolv_application_slug'] ?? null,
                'github_repository_id' => $validated['github_repository_id'] ?? null,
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
    public function show(DashboardRangeRequest $request, MonitoredSystem $monitoredSite): Response
    {
        $this->authorize('view', $monitoredSite);

        // One page per site: the dashboard's figures, charts and agent data
        // (deferred and refreshed as before), plus the site's own record.
        $now = Carbon::now();
        $endDate = $request->endDate($now);
        $startDate = $request->startDate($endDate);
        $user = $request->user();
        $canEdit = $user->can('update', $monitoredSite);
        $canManageTicket = $user->can('manageOutageTicket', $monitoredSite);

        return Inertia::render('MonitoredSites/Show', [
            ...$this->siteDashboard->props($monitoredSite->id, $startDate, $endDate, $now, $request->resourceDays()),
            // With the acknowledgement fields for the site header.
            'site' => fn (): MonitoredSystem => $this->siteRecord($monitoredSite)->withOutageAcknowledgement()
                // Open ticket in the header: an alerted outage with no Resolv ticket yet.
                ->setAttribute('can_open_ticket', $canManageTicket && $this->resolvOutages->canOpenFor($monitoredSite))
                // Notify ISP in the header, while WatchTowerX sends ISP emails itself.
                ->setAttribute('isp_email', $user->can('notifyIsp', $monitoredSite) ? $this->ispOutageEmail->forSiteHeader($monitoredSite) : null),
            'siteContacts' => fn (): array => $this->siteContacts($monitoredSite, $canEdit),
            'outageTickets' => fn (): array => $this->outageTickets->forSite($monitoredSite, $canManageTicket),
            'canEditSite' => $canEdit,
            'canManageMaintenance' => $user->can('manageMaintenance', $monitoredSite),
            'canManageCronJobs' => $user->can('manageCronJobs', $monitoredSite),
            'maintenanceSchedules' => fn (): array => $this->maintenanceSchedules->forSite($monitoredSite),
        ]);
    }

    /**
     * The site's own alert contacts. Addresses go only to those who may edit
     * the site, as on Edit site; the rest see who is told, not where.
     *
     * @return list<array{id: int, name: string, email?: string, is_active: bool}>
     */
    private function siteContacts(MonitoredSystem $monitoredSite, bool $withEmail): array
    {
        return $this->contactService->getContactsForSystem($monitoredSite)
            ->map(fn (AlertContact $contact): array => [
                'id' => $contact->id,
                'name' => $contact->name,
                ...($withEmail ? ['email' => $contact->email] : []),
                'is_active' => $contact->is_active,
            ])->values()->all();
    }

    /**
     * The site with its latest alerts and checks, ISP, server and repository,
     * its outage and missed-beacon counts, and its open outage ticket.
     */
    private function siteRecord(MonitoredSystem $monitoredSite): MonitoredSystem
    {
        $monitoredSite->load(['alerts' => function ($query) {
            $query->orderBy('created_at', 'desc')->limit(20);
        }, 'statusLogs' => function ($query) {
            $query->latest('checked_at')->limit(self::RECENT_CHECKS_SHOWN);
        }, 'isp', 'server:id,name', 'githubRepository:id,full_name']);

        $counts = $this->incidentCounting->countOutagesForSystemsBulk([$monitoredSite->id], now()->subDay(), now());
        $monitoredSite->errors_24h = $counts[$monitoredSite->id]['total'] ?? 0;
        $monitoredSite->errors_24h_http = $counts[$monitoredSite->id]['http'] ?? 0;
        $monitoredSite->errors_24h_beacon = $counts[$monitoredSite->id]['beacon'] ?? 0;

        $missedBeacons = $this->incidentCounting->countMissedBeaconsForSystemsBulk([$monitoredSite->id], now()->subDays(30), now());
        $monitoredSite->missed_beacons_30d = $missedBeacons[$monitoredSite->id] ?? 0;

        // The Resolv ticket of the outage under way, for the header: a link
        // once it is open, else whether it is still opening or failed.
        $monitoredSite->setAttribute('open_ticket', $monitoredSite->resolvOutageTickets()->ongoing()
            ->latest('id')
            ->first(['reference_id', 'ticket_url', 'status'])?->only(['reference_id', 'ticket_url', 'status']));

        return $monitoredSite;
    }

    /**
     * Show the form for editing the specified monitored site.
     */
    public function edit(MonitoredSystem $monitoredSite): Response
    {
        $this->authorize('update', $monitoredSite);

        $isps = Isp::active()->orderBy('name')->get(['id', 'name', 'code']);
        $telegramConfigs = TelegramConfig::active()->orderBy('name')->get(['id', 'name', 'description']);

        $missedBeacons = $this->incidentCounting->countMissedBeaconsForSystemsBulk([$monitoredSite->id], now()->subDays(30), now());
        $monitoredSite->missed_beacons_30d = $missedBeacons[$monitoredSite->id] ?? 0;

        return Inertia::render('MonitoredSites/Edit', [
            'site' => $monitoredSite,
            'isps' => $isps,
            'servers' => Server::active()->orderBy('name')->get(['id', 'name']),
            'githubRepositories' => $this->githubRepositoryOptions(),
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
    public function update(UpdateMonitoredSiteRequest $request, MonitoredSystem $monitoredSite): RedirectResponse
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
                'server_id' => $validated['server_id'] ?? null,
                'env_type' => $validated['type'] ?? null,
                'verify_ssl' => $validated['verify_ssl'] ?? true,
                'resolv_application_slug' => $validated['resolv_application_slug'] ?? null,
                'github_repository_id' => $validated['github_repository_id'] ?? null,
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
                // Only when the form sent it, so a client that leaves it out keeps the site's CCs.
                ...(array_key_exists('isp_cc_emails', $validated) ? ['isp_cc_emails' => $validated['isp_cc_emails']] : []),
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
    public function destroy(MonitoredSystem $monitoredSite): RedirectResponse
    {
        $this->authorize('delete', $monitoredSite);

        $monitoredSite->delete();

        return redirect()->route('monitored-sites.index')
            ->with('message', 'Monitored site deleted successfully.');
    }

    /**
     * Restore the specified soft deleted monitored site.
     */
    public function restore($monitoredSiteId): RedirectResponse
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
    public function forceDelete($monitoredSiteId): RedirectResponse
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
    public function toggleActive(MonitoredSystem $monitoredSite): RedirectResponse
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
    public function regenerateApiToken(MonitoredSystem $monitoredSite): RedirectResponse
    {
        $this->authorize('regenerateApiToken', $monitoredSite);

        $newToken = $monitoredSite->generateApiToken();

        return redirect()->route('monitored-sites.edit', $monitoredSite->id)
            ->with('newApiToken', $newToken)
            ->with('message', 'API token regenerated. Copy it now — it will not be shown again.');
    }

    /**
     * "Run check now": one HTTP check through the same path as the scheduled ones
     * (same address guard, same failure rules and alerts). Rate-limited by route.
     */
    public function runCheck(MonitoredSystem $monitoredSite): RedirectResponse
    {
        $this->authorize('runCheck', $monitoredSite);

        if (! $monitoredSite->is_active || ! $monitoredSite->http_checks_enabled || $monitoredSite->type !== 'Website') {
            return back()->with('error', "{$monitoredSite->name} is not being checked over HTTP, so there is nothing to run.");
        }

        $result = $this->urlMonitor->monitorSite($monitoredSite);

        // A first failure comes back as "Up" with a warning: still report it as a failure.
        $passed = $result['status'] === 'Up' && ! isset($result['warning']);

        return back()->with($passed ? 'success' : 'error', $this->checkResultMessage($monitoredSite, $result));
    }

    /**
     * @param  array<string, mixed>  $result  what UrlMonitorService::monitorSite() returned
     */
    private function checkResultMessage(MonitoredSystem $site, array $result): string
    {
        if (isset($result['warning'])) {
            return "{$site->name} failed this check ({$site->last_error}). It is marked down only after repeated failures.";
        }

        if ($result['status'] === 'Up') {
            $time = isset($result['response_time']) ? ' · '.round((float) $result['response_time']).' ms' : '';

            return "{$site->name} is up{$time}.";
        }

        return "{$site->name} is down · ".($result['error'] ?? 'unknown error').'.';
    }

    /**
     * "I'm on it": acknowledge the site's current outage.
     */
    public function acknowledgeOutage(Request $request, MonitoredSystem $monitoredSite, OutageAcknowledgementService $acknowledgements): RedirectResponse
    {
        $this->authorize('acknowledgeOutage', $monitoredSite);

        if ($monitoredSite->is_online !== false) {
            return back()->with('error', "{$monitoredSite->name} is not down, so there is nothing to acknowledge.");
        }

        $acknowledgements->acknowledge($monitoredSite, $request->user());

        return back()->with('success', "Outage on {$monitoredSite->name} acknowledged.");
    }

    /**
     * Export monitored sites to CSV.
     */
    public function export(Request $request, CsvExporter $csv): StreamedResponse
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

        return $csv->download('monitored_sites', [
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
        ], $sites->map(fn ($site) => [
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
        ]));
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
