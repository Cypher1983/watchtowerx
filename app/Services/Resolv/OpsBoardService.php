<?php

declare(strict_types=1);

namespace App\Services\Resolv;

use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemCronJob;
use App\Models\Server;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Builds the Ops Board from Resolv's ticket list and per-application summary.
 * Results are cached for 30 seconds; when Resolv cannot be reached the board
 * keeps showing the last good result and says since when Resolv is down.
 */
class OpsBoardService
{
    public const STATUS_FILTERS = ['open,pending', 'open', 'pending', 'resolved', 'closed'];

    public const PRIORITY_FILTERS = ['low', 'medium', 'high', 'urgent'];

    public const SLA_FILTERS = ['at-risk', 'breached'];

    private const DEFAULT_STATUS = 'open,pending';

    private const CACHE_SECONDS = 30;

    private const LAST_GOOD_SECONDS = 86400;

    /** Tickets per page of the Tickets tab, the most Resolv returns at once. */
    public const PER_PAGE = 100;

    /** The furthest page the board asks for: past it, narrow the filters. */
    public const MAX_PAGE = 1000;

    private const CACHE_PREFIX = 'ops_board:';

    private const UNREACHABLE_KEY = 'ops_board:unreachable_since';

    /** Bumped when a ticket changes from here, so cached boards are read afresh. */
    private const GENERATION_KEY = 'ops_board:generation';

    private const FEEDBACK_LIMIT = 10;

    private const FEEDBACK_CACHE_PREFIX = 'ops_board:feedback:';

    private const HTTP_UNPROCESSABLE = 422;

    public function __construct(private readonly ResolvClient $resolv) {}

    /**
     * @param  array{status?: ?string, priority?: ?string, application?: ?string, sla?: ?string}  $filters
     * @param  int  $page  the page of the ticket list; tiles and totals do not depend on it
     * @return array<string, mixed>
     */
    public function board(array $filters, int $page = 1): array
    {
        $filters = $this->normalise($filters);
        $page = max(1, min($page, self::MAX_PAGE));

        if (! $this->resolv->isEnabled()) {
            return [
                'enabled' => false,
                'filters' => $filters,
                'tickets' => [],
                'total' => 0,
                'page' => 1,
                'last_page' => 1,
                'per_page' => self::PER_PAGE,
                'systems' => $this->systems([]),
                'totals' => null,
                'fetched_at' => null,
                'unreachable_since' => null,
                'error' => null,
            ];
        }

        $result = $this->cached($filters, $page);

        // Outage tickets are matched against the first page of open tickets, not the filtered list.
        $default = $this->normalise([]);
        $open = $filters === $default && $page === 1 ? $result : $this->cached($default, 1);

        return [
            'enabled' => true,
            'filters' => $filters,
            ...Arr::except($result, 'summary'),
            'page' => $page,
            'last_page' => max(1, (int) ceil($result['total'] / self::PER_PAGE)),
            'per_page' => self::PER_PAGE,
            'systems' => $this->systems($result['summary'], $open['tickets']),
            'totals' => $this->totals($result['summary']),
        ];
    }

    /**
     * One ticket with its thread, read live: the panel is opened on purpose, so
     * it should show the latest replies rather than a cached copy.
     */
    public function ticket(string $reference): ResolvResponse
    {
        return $this->resolv->ticket($reference);
    }

    /**
     * The latest client feedback, for one application or all, cached like the
     * board. It is read apart from the tickets so that a key without the
     * feedback:read scope, or a failed call, leaves the rest of the board intact.
     *
     * @return array{items: list<array<string, mixed>>, fetched_at: ?string, error: ?string}
     */
    public function feedback(?string $application): array
    {
        if (! $this->resolv->isEnabled()) {
            return ['items' => [], 'fetched_at' => null, 'error' => null];
        }

        $key = self::FEEDBACK_CACHE_PREFIX.($application ?? '*');

        return Cache::remember($key.':fresh', self::CACHE_SECONDS, fn (): array => $this->fetchFeedback($key, $application));
    }

    /**
     * @return array{items: list<array<string, mixed>>, fetched_at: ?string, error: ?string}
     */
    private function fetchFeedback(string $key, ?string $application): array
    {
        $response = $this->resolv->feedback(array_filter([
            'application' => $application,
            'per_page' => self::FEEDBACK_LIMIT,
        ]));

        // Resolv refuses an application it does not know: that system simply has no feedback.
        if ($response->ok || $response->status === self::HTTP_UNPROCESSABLE) {
            $good = [
                'items' => $response->ok && is_array($response->data()) ? array_values($response->data()) : [],
                'fetched_at' => now()->toIso8601String(),
                'error' => null,
            ];

            Cache::put($key.':last', $good, self::LAST_GOOD_SECONDS);

            return $good;
        }

        $last = Cache::get($key.':last') ?? ['items' => [], 'fetched_at' => null];

        return [...$last, 'error' => $response->error];
    }

    /**
     * One page of tickets and the summary for these filters, read from Resolv
     * at most once every CACHE_SECONDS.
     *
     * @param  array{status: string, priority: ?string, application: ?string, sla: ?string}  $filters
     * @return array<string, mixed>
     */
    private function cached(array $filters, int $page): array
    {
        // Page 1 keeps the key it had before paging, so its cached copies stay valid.
        $key = self::CACHE_PREFIX.md5((string) json_encode($filters)).($page === 1 ? '' : ':page:'.$page);
        // Only the fresh copy follows the generation: the last good copy outlives a change.
        $fresh = $key.':fresh'.$this->generationSuffix();

        return Cache::remember($fresh, self::CACHE_SECONDS, fn (): array => $this->fetch($key, $filters, $page));
    }

    /**
     * After WatchTowerX changes a ticket, every filter's board reads Resolv
     * again instead of showing the ticket as it was for up to CACHE_SECONDS.
     */
    public function forgetFreshTickets(): void
    {
        Cache::add(self::GENERATION_KEY, 0, self::LAST_GOOD_SECONDS);
        Cache::increment(self::GENERATION_KEY);
    }

    private function generationSuffix(): string
    {
        $generation = (int) Cache::get(self::GENERATION_KEY, 0);

        return $generation === 0 ? '' : ':gen:'.$generation;
    }

    /**
     * @param  array<string, ?string>  $filters
     * @return array<string, mixed>
     */
    private function fetch(string $key, array $filters, int $page): array
    {
        $tickets = $this->resolv->tickets([...array_filter($filters), 'per_page' => self::PER_PAGE, 'page' => $page]);
        $summary = $tickets->ok ? $this->resolv->applicationsSummary() : $tickets;

        if ($tickets->ok && $summary->ok) {
            $good = [
                'tickets' => is_array($tickets->data()) ? $tickets->data() : [],
                'total' => (int) ($tickets->body['meta']['total'] ?? 0),
                'summary' => is_array($summary->data()) ? $summary->data() : [],
                'fetched_at' => now()->toIso8601String(),
                'unreachable_since' => null,
                'error' => null,
            ];

            Cache::put($key.':last', $good, self::LAST_GOOD_SECONDS);
            Cache::forget(self::UNREACHABLE_KEY);

            return $good;
        }

        Cache::add(self::UNREACHABLE_KEY, now()->toIso8601String(), self::LAST_GOOD_SECONDS);

        $last = Cache::get($key.':last') ?? ['tickets' => [], 'total' => 0, 'summary' => [], 'fetched_at' => null];

        return [
            ...$last,
            'unreachable_since' => Cache::get(self::UNREACHABLE_KEY),
            'error' => $summary->error,
        ];
    }

    /**
     * Ticket counts over every application in the summary, linked to a system
     * or not; unlike the ticket list, they ignore the filters. Null until
     * Resolv has answered once.
     *
     * @param  list<array<string, mixed>>  $summary
     * @return array{open: int, pending: int, sla_at_risk: int, sla_breached: int}|null
     */
    private function totals(array $summary): ?array
    {
        if ($summary === []) {
            return null;
        }

        $rows = collect($summary);

        return [
            'open' => (int) $rows->sum('open'),
            'pending' => (int) $rows->sum('pending'),
            'sla_at_risk' => (int) $rows->sum('sla_at_risk'),
            'sla_breached' => (int) $rows->sum('sla_breached'),
        ];
    }

    /**
     * Each linked monitored system with its application's ticket counts, so a
     * system with no open tickets still shows on the board.
     *
     * @param  list<array<string, mixed>>  $summary
     * @param  list<array<string, mixed>>  $openTickets  open and pending tickets, for the outage tickets' details
     * @return list<array<string, mixed>>
     */
    private function systems(array $summary, array $openTickets = []): array
    {
        $counts = collect($summary)->keyBy('slug');
        $ticketsByReference = collect($openTickets)->keyBy('reference_id');

        return MonitoredSystem::query()
            ->where('is_active', true)
            ->whereNotNull('resolv_application_slug')
            ->with([
                'outageAcknowledgedBy:id,name',
                'server:id,name',
                // Newest BeaconX report per system, without its (large) payload.
                'latestHealthLog' => fn ($query) => $query->select([
                    'health_logs.id', 'health_logs.monitored_system_id', 'cpu_usage', 'ram_usage', 'disk_usage', 'health_logs.created_at',
                ]),
                'resolvOutageTickets' => fn ($query) => $query->ongoing()->latest('id')
                    ->select(['id', 'monitored_system_id', 'grouped_into_id', 'status', 'reference_id', 'ticket_url']),
                'resolvOutageTickets.groupedInto' => fn ($query) => $query->select(['id', 'monitored_system_id']),
                'resolvOutageTickets.groupedInto.monitoredSystem' => fn ($query) => $query->select(['id', 'name']),
                'cronJobs' => fn ($query) => $query->orderBy('name')
                    ->select(['id', 'monitored_system_id', 'name', 'status', 'overdue']),
            ])
            ->orderBy('name')
            ->get([
                'id', 'name', 'resolv_application_slug', 'is_online', 'http_online', 'beacon_online',
                'last_downtime_at', 'outage_acknowledged_at', 'outage_acknowledged_by', 'response_times',
                'enable_beaconx_monitoring', 'type', 'http_checks_enabled', 'env_type', 'server_id',
            ])
            ->map(function (MonitoredSystem $system) use ($counts, $ticketsByReference): array {
                $row = $counts->get($system->resolv_application_slug);
                $down = $system->is_online === false;
                $acknowledged = $system->isOutageAcknowledged();

                return [
                    'id' => $system->id,
                    'name' => $system->name,
                    'application' => $system->resolv_application_slug,
                    // Production, Staging or Development: the page filters tiles by it.
                    'environment' => $system->env_type,
                    // The server it runs on, for the wall's "Group by server".
                    'server' => $system->server?->only(['id', 'name']),
                    'is_online' => $system->is_online,
                    // What "Run check now" needs: an HTTP-probed website (the board lists active systems only).
                    'http_checkable' => $system->type === 'Website' && $system->http_checks_enabled,
                    // Only while down: an Up system's last_downtime_at is history, not state.
                    'down_since' => $down ? $system->last_downtime_at?->toIso8601String() : null,
                    'down_sources' => $system->down_sources,
                    'acknowledged_by' => $acknowledged ? ($system->outageAcknowledgedBy->name ?? 'someone') : null,
                    // Newest HTTP probe first (ms); null for beacon-only systems.
                    'response_ms' => isset($system->response_times[0]) ? (int) round((float) $system->response_times[0]) : null,
                    'metrics' => $this->metrics($system),
                    'cron' => $this->cron($system),
                    'outage_ticket' => $down ? $this->outageTicket($system, $ticketsByReference->all()) : null,
                    // The system whose outage this one joined, on the same server.
                    'grouped_with' => $down ? $this->groupedWith($system) : null,
                    // Tickets raised on the system's application since it went down.
                    'outage_reports' => $down ? $this->outageReports($system, $ticketsByReference->values()->all()) : [],
                    // Who an outage of this system affects, as Resolv knows them.
                    'customers' => $this->customers($row),
                    'counts' => $row === null ? null : [
                        'open' => (int) ($row['open'] ?? 0),
                        'pending' => (int) ($row['pending'] ?? 0),
                        'urgent' => (int) ($row['urgent'] ?? 0),
                        'sla_at_risk' => (int) ($row['sla_at_risk'] ?? 0),
                        'sla_breached' => (int) ($row['sla_breached'] ?? 0),
                        'oldest_open_at' => isset($row['oldest_open_at']) ? Carbon::parse($row['oldest_open_at'])->toIso8601String() : null,
                    ],
                ];
            })
            ->values()
            ->all();
    }

    /**
     * The system whose outage ticket this down system's outage joined, because
     * both went down together on one server. Null when it has its own ticket.
     *
     * @return array{id: int, name: string}|null
     */
    private function groupedWith(MonitoredSystem $system): ?array
    {
        $first = $system->resolvOutageTickets->first()?->groupedInto?->monitoredSystem;

        return $first === null ? null : ['id' => $first->id, 'name' => $first->name];
    }

    /**
     * Open tickets on a down system's application raised since it went down,
     * other than the outage ticket itself: most likely reports of the same
     * outage. Oldest first. Taken from the open-and-pending list the board
     * already reads, so its first page bounds them.
     *
     * @param  list<array<string, mixed>>  $openTickets
     * @return list<array{reference_id: string, subject: ?string, url: ?string, created_at: string}>
     */
    private function outageReports(MonitoredSystem $system, array $openTickets): array
    {
        if ($system->last_downtime_at === null) {
            return [];
        }

        $outageReference = $system->resolvOutageTickets->first()?->reference_id;

        return collect($openTickets)
            ->filter(fn (array $ticket): bool => is_string($ticket['reference_id'] ?? null)
                && $ticket['reference_id'] !== $outageReference
                && ($ticket['application']['slug'] ?? null) === $system->resolv_application_slug
                && is_string($ticket['created_at'] ?? null)
                && Carbon::parse($ticket['created_at'])->greaterThanOrEqualTo($system->last_downtime_at))
            ->sortBy(fn (array $ticket): int => Carbon::parse($ticket['created_at'])->getTimestamp())
            ->map(fn (array $ticket): array => [
                'reference_id' => $ticket['reference_id'],
                'subject' => is_string($ticket['subject'] ?? null) ? $ticket['subject'] : null,
                'url' => is_string($ticket['url'] ?? null) ? $ticket['url'] : null,
                'created_at' => Carbon::parse($ticket['created_at'])->toIso8601String(),
            ])
            ->values()
            ->all();
    }

    /**
     * The customers of a system's Resolv application, with their contacts'
     * names and roles (all Resolv shares). Empty when Resolv lists none.
     *
     * @param  array<string, mixed>|null  $row  the application's summary row
     * @return list<array{name: string, contacts: list<array{name: string, role: ?string}>}>
     */
    private function customers(?array $row): array
    {
        return collect($row['customers'] ?? [])
            ->filter(fn ($customer) => is_array($customer) && is_string($customer['name'] ?? null))
            ->map(fn (array $customer): array => [
                'name' => $customer['name'],
                'contacts' => collect($customer['contacts'] ?? [])
                    ->filter(fn ($contact) => is_array($contact) && is_string($contact['name'] ?? null))
                    ->map(fn (array $contact): array => [
                        'name' => $contact['name'],
                        'role' => is_string($contact['role'] ?? null) ? $contact['role'] : null,
                    ])
                    ->values()
                    ->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * The latest BeaconX report, same shape as a server's latest_metrics. Null
     * when BeaconX is off for the system (an old report would read as silent)
     * or it has never reported.
     *
     * @return array{cpu: ?float, ram: ?float, disk: ?float, reported_at: string, stale: bool}|null
     */
    private function metrics(MonitoredSystem $system): ?array
    {
        $log = $system->latestHealthLog;

        if (! $system->enable_beaconx_monitoring || $log === null) {
            return null;
        }

        return [
            'cpu' => $log->cpu_usage,
            'ram' => $log->ram_usage,
            'disk' => $log->disk_usage,
            'reported_at' => $log->created_at->toIso8601String(),
            'stale' => $log->created_at->lessThan(now()->subMinutes(Server::METRICS_STALE_AFTER_MINUTES)),
        ];
    }

    /**
     * The system's cron jobs (BeaconX 9.1+ beaconx-cron), with those that failed,
     * were interrupted or missed their schedule. Null when it reports none.
     *
     * @return array{total: int, problems: list<array{name: string, problem: string}>}|null
     */
    private function cron(MonitoredSystem $system): ?array
    {
        if ($system->cronJobs->isEmpty()) {
            return null;
        }

        return [
            'total' => $system->cronJobs->count(),
            'problems' => $system->cronJobs
                ->filter(fn (MonitoredSystemCronJob $job): bool => $job->problem() !== null)
                ->map(fn (MonitoredSystemCronJob $job): array => ['name' => $job->name, 'problem' => $job->problem()])
                ->values()
                ->all(),
        ];
    }

    /**
     * The ticket WatchTowerX opened (or is opening) in Resolv for the current
     * outage, with its priority, assignee and SLA when it is among the open
     * tickets (null when it is not, e.g. already resolved in Resolv).
     *
     * @param  array<string, array<string, mixed>>  $openTickets  keyed by reference
     * @return array{status: string, reference_id: ?string, url: ?string, priority: ?string, assignee: ?string, sla_due_at: ?string, sla_breached_at: ?string}|null
     */
    private function outageTicket(MonitoredSystem $system, array $openTickets): ?array
    {
        $ticket = $system->resolvOutageTickets->first();

        if ($ticket === null) {
            return null;
        }

        $open = $ticket->reference_id === null ? null : ($openTickets[$ticket->reference_id] ?? null);

        return [
            'status' => $ticket->status,
            'reference_id' => $ticket->reference_id,
            'url' => $ticket->ticket_url,
            'priority' => $open['priority'] ?? null,
            'assignee' => $open['assignee']['name'] ?? null,
            'sla_due_at' => $open['sla_due_at'] ?? null,
            'sla_breached_at' => $open['sla_breached_at'] ?? null,
        ];
    }

    /**
     * @param  array<string, ?string>  $filters
     * @return array{status: string, priority: ?string, application: ?string, sla: ?string}
     */
    private function normalise(array $filters): array
    {
        return [
            'status' => in_array($filters['status'] ?? null, self::STATUS_FILTERS, true) ? $filters['status'] : self::DEFAULT_STATUS,
            'priority' => in_array($filters['priority'] ?? null, self::PRIORITY_FILTERS, true) ? $filters['priority'] : null,
            'application' => filled($filters['application'] ?? null) ? $filters['application'] : null,
            'sla' => in_array($filters['sla'] ?? null, self::SLA_FILTERS, true) ? $filters['sla'] : null,
        ];
    }
}
