<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\ServerRequest;
use App\Models\Isp;
use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemCronJob;
use App\Models\Server;
use App\Services\Packages\VulnerablePackageService;
use App\Services\Security\SecurityPanelService;
use App\Services\ServerSpecService;
use App\Services\ServerStackService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ServerController extends Controller
{
    /** Alerts listed on a server's page. */
    private const RECENT_ALERTS = 15;

    public function __construct(
        private readonly ServerStackService $stacks,
        private readonly ServerSpecService $specs,
        private readonly VulnerablePackageService $vulnerablePackages,
        private readonly SecurityPanelService $security,
    ) {}

    public function index(): Response
    {
        $this->authorize('viewAny', Server::class);

        $servers = Server::withTrashed()
            ->with([
                'isp:id,name',
                // Newest BeaconX report per active site, without its (large) payload.
                'monitoredSystems' => fn ($query) => $query->select(['id', 'server_id'])->where('is_active', true),
                'monitoredSystems.latestHealthLog' => fn ($query) => $query->select([
                    'health_logs.id', 'health_logs.monitored_system_id', 'cpu_usage', 'ram_usage', 'disk_usage', 'health_logs.created_at',
                ]),
            ])
            ->withCount([
                'monitoredSystems',
                'monitoredSystems as down_count' => fn ($query) => $query->where('is_active', true)->where('is_online', false),
                'monitoredSystems as up_count' => fn ($query) => $query->where('is_active', true)->where('is_online', true),
                'monitoredSystems as beacon_silent_count' => fn ($query) => $query->where('is_active', true)
                    ->where('enable_beaconx_monitoring', true)->where('beacon_online', false),
                'cronJobs as cron_problem_count' => fn ($query) => $query->where('monitored_systems.is_active', true)->withProblem(),
                'alerts as alerts_24h_count' => fn ($query) => $query->where('alerts.created_at', '>=', now()->subDay()),
            ])
            ->orderBy('name')
            ->get()
            ->each(function (Server $server): void {
                $server->setAttribute('latest_metrics', $server->latestReportedMetrics());
                $server->unsetRelation('monitoredSystems');
            });

        return Inertia::render('Servers/Index', ['servers' => $servers]);
    }

    public function create(): Response
    {
        $this->authorize('create', Server::class);

        return Inertia::render('Servers/Create', ['isps' => $this->isps()]);
    }

    public function store(ServerRequest $request): RedirectResponse
    {
        $server = Server::create($request->validated());

        return redirect()->route('servers.show', $server)->with('message', 'Server created.');
    }

    public function show(Server $server): Response
    {
        $this->authorize('view', $server);

        $server->load([
            'isp:id,name',
            'monitoredSystems' => fn ($query) => $query->orderBy('name'),
            'monitoredSystems.latestHealthLog' => fn ($query) => $query->select([
                'health_logs.id', 'health_logs.monitored_system_id', 'cpu_usage', 'ram_usage', 'disk_usage', 'health_logs.created_at',
            ]),
        ]);
        $latestMetrics = $server->latestReportedMetrics();
        $server->monitoredSystems->each->unsetRelation('latestHealthLog');

        return Inertia::render('Servers/Show', [
            'server' => $server,
            'reportedStacks' => $this->stacks->reportedStacks($server),
            'reportedSpecs' => $this->specs->reportedSpecs($server),
            'osUpdates' => $this->specs->reportedOsUpdates($server),
            'latestMetrics' => $latestMetrics,
            'cronJobs' => $this->cronJobs($server),
            'packageAdvisories' => $this->packageAdvisories($server),
            'securityFindings' => $this->security->forServer($server),
            'suggestedSystems' => $this->suggestedSystems($server),
            'recentAlerts' => $server->alerts()
                ->with('system:id,name')
                ->latest('alerts.created_at')
                ->take(self::RECENT_ALERTS)
                ->get(['alerts.id', 'alerts.system_id', 'alerts.alert_type', 'alerts.message', 'alerts.created_at']),
        ]);
    }

    /**
     * Assign a system the page suggested (its agent reports this server's hostname).
     */
    public function assignSystem(Server $server, MonitoredSystem $monitoredSystem): RedirectResponse
    {
        $this->authorize('update', $server);

        $monitoredSystem->update(['server_id' => $server->id]);

        return redirect()->route('servers.show', $server)->with('message', "{$monitoredSystem->name} assigned to {$server->name}.");
    }

    /**
     * Copy the specs the server's BeaconX agents agree on into its own fields.
     */
    public function applyReportedSpecs(Request $request, Server $server): RedirectResponse
    {
        $this->authorize('update', $server);

        $validated = $request->validate([
            'fields' => 'required|array|min:1',
            'fields.*' => ['string', Rule::in(ServerSpecService::FIELDS)],
        ]);

        $applied = count($this->specs->applyReported($server, $validated['fields']));
        $message = $applied === 0 ? 'Nothing to apply: the reports changed or the sites disagree.' : 'Applied '.$applied.' reported '.Str::plural('value', $applied).'.';

        return redirect()->route('servers.show', $server)->with('message', $message);
    }

    /**
     * Active systems on no server whose agent reports this server's hostname, in
     * full or its first label (an agent often reports the short name).
     *
     * @return Collection<int, MonitoredSystem>
     */
    private function suggestedSystems(Server $server): Collection
    {
        $hostname = strtolower(trim((string) $server->hostname));

        if ($hostname === '') {
            return new Collection;
        }

        return MonitoredSystem::query()
            ->whereNull('server_id')
            ->where('is_active', true)
            ->whereIn('reported_hostname', array_unique([$hostname, explode('.', $hostname)[0]]))
            ->orderBy('name')
            ->get(['id', 'name', 'reported_hostname']);
    }

    /**
     * The cron jobs the server's active apps report, those that need attention first.
     *
     * @return list<array<string, mixed>>
     */
    private function cronJobs(Server $server): array
    {
        return $server->cronJobs()
            ->where('monitored_systems.is_active', true)
            ->with('monitoredSystem:id,name')
            ->get()
            ->sortBy(fn (MonitoredSystemCronJob $job) => [$job->problem() === null ? 1 : 0, $job->name, $job->monitoredSystem->name])
            ->map(fn (MonitoredSystemCronJob $job) => [
                'id' => $job->id,
                'name' => $job->name,
                'system' => ['id' => $job->monitoredSystem->id, 'name' => $job->monitoredSystem->name],
                'status' => $job->status,
                'problem' => $job->problem(),
                'exit_code' => $job->exit_code,
                'schedule' => $job->schedule,
                'finished_at' => $job->finished_at?->toIso8601String(),
                'last_success_at' => $job->last_success_at?->toIso8601String(),
            ])
            ->values()
            ->all();
    }

    /**
     * The vulnerable packages of the server's active sites, worst first, and how many
     * of those sites report their packages at all (BeaconX 9.3+).
     *
     * @return array{reporting_sites: int, vulnerable: list<array<string, mixed>>}
     */
    private function packageAdvisories(Server $server): array
    {
        $systems = $server->monitoredSystems()
            ->where('is_active', true)
            ->whereNotNull('packages_reported_at')
            ->get(['monitored_systems.id', 'monitored_systems.name'])
            ->keyBy('id');

        $vulnerable = [];

        foreach ($this->vulnerablePackages->forSystems($systems->keys()->all()) as $systemId => $packages) {
            foreach ($packages as $package) {
                $vulnerable[] = ['system' => ['id' => $systemId, 'name' => $systems[$systemId]->name], ...$package];
            }
        }

        usort($vulnerable, fn (array $a, array $b) => VulnerablePackageService::rank($a['severity']) <=> VulnerablePackageService::rank($b['severity']));

        return ['reporting_sites' => $systems->count(), 'vulnerable' => $vulnerable];
    }

    public function edit(Server $server): Response
    {
        $this->authorize('update', $server);

        return Inertia::render('Servers/Edit', ['server' => $server, 'isps' => $this->isps()]);
    }

    public function update(ServerRequest $request, Server $server): RedirectResponse
    {
        $server->update($request->validated());

        return redirect()->route('servers.show', $server)->with('message', 'Server updated.');
    }

    public function destroy(Server $server): RedirectResponse
    {
        $this->authorize('delete', $server);

        $server->delete();

        return redirect()->route('servers.index')->with('message', 'Server deleted.');
    }

    public function restore(int $serverId): RedirectResponse
    {
        $server = Server::onlyTrashed()->findOrFail($serverId);
        $this->authorize('restore', $server);

        $server->restore();

        return redirect()->route('servers.index')->with('message', 'Server restored.');
    }

    /**
     * Hosting providers to choose from.
     *
     * @return Collection<int, Isp>
     */
    private function isps(): Collection
    {
        return Isp::active()->orderBy('name')->get(['id', 'name']);
    }
}
