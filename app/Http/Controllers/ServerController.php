<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\ServerRequest;
use App\Models\Isp;
use App\Models\Server;
use App\Services\ServerStackService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class ServerController extends Controller
{
    public function __construct(private readonly ServerStackService $stacks) {}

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

        $server->load(['isp:id,name', 'monitoredSystems' => fn ($query) => $query->orderBy('name')]);

        return Inertia::render('Servers/Show', [
            'server' => $server,
            'reportedStacks' => $this->stacks->reportedStacks($server),
        ]);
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
