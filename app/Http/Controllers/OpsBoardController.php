<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\Environment;
use App\Http\Requests\ResolvTicketActionRequest;
use App\Services\AlertSoundService;
use App\Services\GitHub\DeployContextService;
use App\Services\MonitoredSystemServices\AlertPolicy;
use App\Services\Resolv\OpsBoardService;
use App\Services\Resolv\OpsBoardStatsService;
use App\Services\Resolv\OpsBoardTimelineService;
use App\Services\Resolv\ResolvTicketActionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class OpsBoardController extends Controller
{
    public function __construct(
        private readonly OpsBoardService $board,
        private readonly DeployContextService $deploys,
        private readonly OpsBoardStatsService $stats,
        private readonly OpsBoardTimelineService $timeline,
        private readonly AlertSoundService $sounds,
        private readonly ResolvTicketActionService $ticketActions,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('view-ops-board');

        $validated = $request->validate([
            'status' => ['nullable', Rule::in(OpsBoardService::STATUS_FILTERS)],
            'priority' => ['nullable', Rule::in(OpsBoardService::PRIORITY_FILTERS)],
            'application' => ['nullable', 'string', 'max:100', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'sla' => ['nullable', Rule::in(OpsBoardService::SLA_FILTERS)],
            // The page of the Tickets tab.
            'page' => ['nullable', 'integer', 'min:1', 'max:'.OpsBoardService::MAX_PAGE],
            // The full-screen wallboard for a screen on the support floor.
            'tv' => ['nullable', 'boolean'],
        ]);
        $filters = Arr::except($validated, ['tv', 'page']);
        // The board itself is filtered in the browser; the 30-day figures are measured here.
        $environment = Environment::fromQuery($request->query('env'));

        $board = $this->board->board($filters, (int) ($validated['page'] ?? 1));

        $tv = (bool) ($validated['tv'] ?? false);

        return Inertia::render('OpsBoard/Index', [
            'board' => $board,
            'tv' => $tv,
            // How each event sounds, as Settings > Alert sounds has it; only the TV plays them.
            'sounds' => fn (): ?array => $tv ? $this->sounds->forBoard() : null,
            // Environments whose events the TV shows but does not sound (Settings > Alerts by environment).
            'quietEnvironments' => fn (): array => $tv ? app(AlertPolicy::class)->silentEnvironments() : [],
            // Deploys and builds are Repos-page data: only for those who may see it.
            'github' => Gate::allows('view-repos')
                ? $this->deploys->forSystems(array_column($board['systems'], 'id'))
                : null,
            // A second Resolv call: loaded after the page so it never holds the board up.
            'feedback' => Inertia::defer(fn (): array => $this->board->feedback($board['filters']['application'])),
            // 30-day uptime and recovery read the monitoring history: also after the page.
            'stats' => Inertia::defer(fn (): array => $this->stats->stats($environment)),
            // Outages, ticket events and (for those who may see repositories) deploys.
            'timeline' => Inertia::defer(fn (): array => $this->timeline->timeline(Gate::allows('view-repos'))),
        ]);
    }

    /**
     * JSON for the ticket detail panel. Resolv being down is a 502, not a 500:
     * the panel shows the reason and keeps its Open in Resolv link. Those who
     * may change tickets may read them too: the site page and the alert panel
     * load the outage ticket's state for their actions.
     */
    public function ticket(string $reference): JsonResponse
    {
        abort_unless(Gate::any(['view-ops-board', 'manage-resolv-tickets']), 403);

        $response = $this->board->ticket($reference);

        if (! $response->ok) {
            $status = $response->status === 404 ? 404 : 502;

            return response()->json(['message' => $response->error ?? 'Resolv could not be reached.'], $status);
        }

        return response()->json(['data' => $response->data()]);
    }

    /**
     * Assign a ticket to the signed-in user or to nobody, or change its status
     * or priority, in Resolv. JSON for the ticket panel: the ticket as the
     * board lists it, or the reason Resolv refused.
     */
    public function updateTicket(ResolvTicketActionRequest $request, string $reference): JsonResponse
    {
        $result = $this->ticketActions->update($request->user(), $reference, $request->changes());

        if (! $result['ok']) {
            return response()->json(['message' => $result['message']], $result['status']);
        }

        return response()->json(['data' => $result['ticket']]);
    }
}
