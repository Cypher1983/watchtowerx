<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\Environment;
use App\Http\Requests\DashboardRangeRequest;
use App\Models\Alert;
use App\Models\EmailProcessing;
use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemCronJob;
use App\Models\ResolvOutageTicket;
use App\Models\TelegramActivity;
use App\Services\MonitoredSystemServices\DailyStatusService;
use App\Services\MonitoredSystemServices\DashboardAnalyticsService;
use App\Services\MonitoredSystemServices\IncidentCountingService;
use App\Services\Packages\VulnerablePackageService;
use App\Services\ServerSpecService;
use App\Services\SystemServices\TimezoneService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class DashboardsController extends Controller
{
    /** Dashboard site order: what needs attention first. */
    private const RANK_DOWN = 0;

    private const RANK_PENDING = 1;

    /** Up, but with cron jobs that failed, were interrupted or are overdue. */
    private const RANK_CRON_PROBLEM = 2;

    private const RANK_HEALTHY = 3;

    /** How many alerts the Overview's "Recent events" card lists. */
    private const RECENT_EVENTS = 6;

    /** How many alerts the System alerts tab lists, newest first. */
    private const RECENT_ALERTS = 100;

    public function __construct(
        private readonly IncidentCountingService $incidentCounting,
        private readonly DashboardAnalyticsService $analytics,
        private readonly DailyStatusService $dailyStatus,
        private readonly VulnerablePackageService $vulnerablePackages,
        private readonly ServerSpecService $serverSpecs,
    ) {}

    public function recentalerts(Request $request): Response
    {
        $this->authorize('viewAny', Alert::class);

        $environment = Environment::fromQuery($request->query('env'));

        $alerts = Alert::with(['system:id,name,env_type,server_id', 'system.server:id,name'])
            ->whereHas('system', fn ($query) => $query->inEnvironment($environment))
            ->latest()->take(self::RECENT_ALERTS)->get();

        if (Gate::allows('manage-resolv-tickets')) {
            $this->withOpenTickets($alerts);
        }

        return Inertia::render('RecentAlerts', [
            'alerts' => $alerts,
        ]);
    }

    /**
     * Gives each alert's site its open outage ticket (reference and link) or
     * null, for the alert panel's ticket actions. One query for all the sites.
     *
     * @param  Collection<int, Alert>  $alerts
     */
    private function withOpenTickets(Collection $alerts): void
    {
        $tickets = ResolvOutageTicket::ongoing()
            ->where('status', ResolvOutageTicket::STATUS_OPENED)
            ->whereNotNull('reference_id')
            ->whereIn('monitored_system_id', $alerts->pluck('system.id')->filter()->unique())
            ->latest('id')
            ->get(['monitored_system_id', 'reference_id', 'ticket_url'])
            ->unique('monitored_system_id')
            ->keyBy('monitored_system_id');

        $alerts->each(fn (Alert $alert) => $alert->system?->setAttribute(
            'open_ticket',
            $tickets->get($alert->system->id)?->only(['reference_id', 'ticket_url']),
        ));
    }

    public function telegramactivity(Request $request): Response
    {
        $this->authorize('viewAny', TelegramActivity::class);

        $search = $request->get('search');
        $perPage = $request->get('per_page', 15);
        $status = in_array($request->get('status'), TelegramActivity::STATUSES, true) ? $request->get('status') : null;

        $telegram = TelegramActivity::query()
            ->when($search, function ($query, $search) {
                $query->where('message_text', 'like', "%{$search}%");
            })
            ->when($status, fn ($query, string $status) => $query->withStatus($status))
            ->withResent()
            ->orderBy('sent_at', 'desc')
            ->paginate($perPage)
            ->withQueryString();

        $telegram->getCollection()->transform(function (TelegramActivity $t) {
            $t->setAttribute('time', $t->sent_at->diffForHumans());
            $t->setAttribute('can_resend', $t->canBeResent());

            return $t;
        });

        return Inertia::render('TelegramActivity/Index', [
            'telegram' => $telegram,
            'filters' => [
                'search' => $search,
                'per_page' => $perPage,
                'status' => $status,
            ],
            // Not sent: failed, and held while Telegram was paused.
            'statusCounts' => collect([TelegramActivity::STATUS_FAILED, TelegramActivity::STATUS_HELD])
                ->mapWithKeys(fn (string $s): array => [$s => TelegramActivity::query()->withStatus($s)->count()]),
            'canResend' => Gate::allows('resend', new TelegramActivity),
        ]);
    }

    public function showtelegramactivity(TelegramActivity $telegramActivity): Response
    {
        $this->authorize('view', $telegramActivity);

        return Inertia::render('TelegramActivity/Show', [
            'activity' => [
                'id' => $telegramActivity->id,
                'message_text' => $telegramActivity->message_text,
                'sent_at' => $telegramActivity->sent_at,
                'formatted_sent_at' => $telegramActivity->sent_at->format(TimezoneService::DISPLAY_DATETIME),
                'time_ago' => $telegramActivity->sent_at->diffForHumans(),
                'channel' => $telegramActivity->channel,
                'kind' => $telegramActivity->kind,
                'status' => $telegramActivity->status,
                'error' => $telegramActivity->error,
                'telegram_message_id' => $telegramActivity->telegram_message_id,
                'resend_of_id' => $telegramActivity->resend_of_id,
                'can_resend' => $telegramActivity->canBeResent(),
            ],
            'canResend' => Gate::allows('resend', $telegramActivity),
        ]);
    }

    public function index(DashboardRangeRequest $request): Response
    {
        set_time_limit(120);

        Gate::authorize('view-dashboard');

        // Validated and capped range; defaults to the last 30 days.
        $endDate = $request->endDate(Carbon::now());
        $startDate = $request->startDate($endDate);
        // ?env=staging, ?env=all; production when absent, as on every page.
        $environment = Environment::fromQuery($request->query('env'));

        // Shared by the systems list and the summary; loaded at most once per request.
        $systems = null;
        $loadSystems = function () use (&$systems, $environment): Collection {
            return $systems ??= $this->activeSystemsWithIncidents($environment);
        };

        // Every prop is a closure, so a partial reload (e.g. the 30-second refresh)
        // only computes the props it asks for. The charts are the slowest part, so
        // they load in a second request once the page is on screen.
        return Inertia::render('Dashboard', [
            'systems' => fn () => $loadSystems(),
            'uptimeChartData' => Inertia::defer(fn () => $this->analytics->getUptimeChartData($startDate, $endDate, $environment), 'charts'),
            'errorsPerIspChartData' => Inertia::defer(fn () => $this->analytics->getErrorsPerIspChartData($startDate, $endDate, $environment), 'charts'),
            // Latest alerts for the "Recent events" card; refreshed with the live props.
            'recentAlerts' => fn () => $request->user()?->can('viewAny', Alert::class)
                ? Alert::with('system:id,name')
                    ->whereHas('system', fn ($query) => $query->inEnvironment($environment))
                    ->latest()->take(self::RECENT_EVENTS)->get(['id', 'system_id', 'alert_type', 'message', 'created_at'])
                : null,
            // One status per site per day for the System Health strips.
            'dailyStatus' => Inertia::defer(fn () => $this->dailyStatus->forSystems($loadSystems(), $startDate, $endDate), 'charts'),
            // How many vulnerable packages each listed system has, for "Also waiting";
            // systems without any are left out. Matching versions is slow, so it
            // loads with the charts rather than with every refresh.
            'vulnerablePackages' => Inertia::defer(fn () => array_map(
                'count',
                $this->vulnerablePackages->forSystems($loadSystems()->pluck('id')->all()),
            ), 'charts'),
            // The listed sites' servers with security updates or a reboot waiting, for
            // "Also waiting"; with the charts, as the server page's lookup is not free.
            'osUpdates' => Inertia::defer(fn () => $this->serversWaitingForUpdates($loadSystems()), 'charts'),
            'summary' => fn () => $this->summary($loadSystems(), $startDate, $endDate, $environment),
            'dateRange' => [
                'start_date' => $startDate->format('Y-m-d'),
                'end_date' => $endDate->format('Y-m-d'),
            ],
        ]);
    }

    /**
     * Active systems with their incidents in the last 24 hours and missed beacons in
     * the last 30 days, most incidents first.
     *
     * @return Collection<int, MonitoredSystem>
     */
    private function activeSystemsWithIncidents(?Environment $environment): Collection
    {
        $systems = MonitoredSystem::where('is_active', 1)
            ->inEnvironment($environment)
            ->with([
                'isp', 'outageAcknowledgedBy:id,name', 'server:id,name',
                // Only the cron jobs that need attention: the rows name those, as on the Ops Board.
                'cronJobs' => fn ($query) => $query->withProblem()->orderBy('name')
                    ->select(['id', 'monitored_system_id', 'name', 'status', 'overdue']),
            ])
            ->orderBy('uptime_30d', 'asc')
            ->get()
            ->map(function ($t) {
                $t->last_checked = $t->last_checked_at
                    ? Carbon::parse($t->last_checked_at)->format(TimezoneService::DISPLAY_DATETIME)
                    : 'Never';

                // Same shape as the Ops Board's, so useSystemHealth's cronLine() reads both.
                $t->setAttribute('cron', [
                    'problems' => $t->cronJobs
                        ->map(fn (MonitoredSystemCronJob $job): array => ['name' => $job->name, 'problem' => $job->problem()])
                        ->values()
                        ->all(),
                ]);
                $t->unsetRelation('cronJobs');

                // For the down banner.
                return $t->withOutageAcknowledgement();
            });

        // Bulk queries rather than one per system.
        $outagesBySystem = $this->incidentCounting->countOutagesForSystemsBulk(
            $systems->pluck('id')->all(),
            now()->subDay(),
            now()
        );
        $missedBeaconsBySystem = $this->incidentCounting->countMissedBeaconsForSystemsBulk(
            $systems->pluck('id')->all(),
            now()->subDays(30),
            now()
        );

        foreach ($systems as $system) {
            $system->status_logs_count_24h = $outagesBySystem[$system->id]['total'] ?? 0;
            $system->missed_beacons_30d = $missedBeaconsBySystem[$system->id] ?? 0;
        }

        // What needs attention now comes first: down, then agent pending, then cron
        // problems, then the healthy ones by recent incidents. Sorting by incidents alone ranked a site
        // that has been down for days (no new transitions) among the healthy ones.
        return $systems
            ->sort(fn (MonitoredSystem $a, MonitoredSystem $b) => $this->dashboardSortKey($a) <=> $this->dashboardSortKey($b))
            ->values();
    }

    /**
     * The servers of these systems whose newest BeaconX report has security
     * updates pending or a reboot required, by name.
     *
     * @param  Collection<int, MonitoredSystem>  $systems
     * @return list<array{id: int, name: string, security: ?int, pending: ?int, reboot_required: ?bool}>
     */
    private function serversWaitingForUpdates(Collection $systems): array
    {
        $servers = $systems->pluck('server')->filter()->unique('id')->keyBy('id');
        $updates = $this->serverSpecs->reportedOsUpdatesForServers($servers->keys()->all());

        return collect($updates)
            ->filter(fn (array $report): bool => ($report['security'] ?? 0) > 0 || $report['reboot_required'] === true)
            ->map(fn (array $report, int $serverId): array => [
                'id' => $serverId,
                'name' => (string) $servers->get($serverId)?->name,
                'security' => $report['security'],
                'pending' => $report['pending'],
                'reboot_required' => $report['reboot_required'],
            ])
            ->sortBy('name')
            ->values()
            ->all();
    }

    /**
     * Status rank (lower first), then most incidents in 24h, then name.
     *
     * @return array{int, int, string}
     */
    private function dashboardSortKey(MonitoredSystem $system): array
    {
        $rank = match (true) {
            $system->status === 'Down' => self::RANK_DOWN,
            $system->beacon_pending => self::RANK_PENDING,
            $system->getAttribute('cron')['problems'] !== [] => self::RANK_CRON_PROBLEM,
            default => self::RANK_HEALTHY,
        };

        return [$rank, -(int) $system->getAttribute('status_logs_count_24h'), (string) $system->name];
    }

    /**
     * The summary cards: system counts, incidents, email volume and uptime.
     *
     * @param  Collection<int, MonitoredSystem>  $systems
     * @return array<string, mixed>
     */
    private function summary(Collection $systems, Carbon $startDate, Carbon $endDate, ?Environment $environment): array
    {
        $todayEmailTotal = EmailProcessing::whereDate('process_date', Carbon::today())
            ->sum('emails_processed');

        $yesterdayEmailTotal = EmailProcessing::whereDate('process_date', Carbon::yesterday())
            ->sum('emails_processed');

        // Whether today was more or less than yesterday
        $emailTrend = 'same';
        $emailDifference = 0;
        if ($todayEmailTotal > $yesterdayEmailTotal) {
            $emailTrend = 'up';
            $emailDifference = $todayEmailTotal - $yesterdayEmailTotal;
        } elseif ($todayEmailTotal < $yesterdayEmailTotal) {
            $emailTrend = 'down';
            $emailDifference = $yesterdayEmailTotal - $todayEmailTotal;
        }

        return [
            'total_systems' => $systems->count(),
            // What an on-call operator needs first: how many active sites are down now.
            'down_now' => $systems->where('status', 'Down')->count(),
            'paused_systems' => MonitoredSystem::where('is_active', 0)->inEnvironment($environment)->count(),
            'online_systems' => MonitoredSystem::where('is_active', 1)->where('is_online', 1)->inEnvironment($environment)->count(),
            'total_active_systems' => MonitoredSystem::where('is_active', 1)->inEnvironment($environment)->count(),
            'errors_last_24h' => $systems->sum('status_logs_count_24h'),
            // beaconx-cron jobs on the active systems, and those that failed, were interrupted or are overdue.
            'cron_jobs_total' => MonitoredSystemCronJob::whereHas('monitoredSystem', fn ($query) => $query
                ->where('is_active', 1)->inEnvironment($environment))->count(),
            'cron_jobs_needing_attention' => $systems->sum(fn (MonitoredSystem $system): int => count($system->getAttribute('cron')['problems'])),
            'total_emails' => $todayEmailTotal,
            'yesterday_emails' => $yesterdayEmailTotal,
            'email_trend' => $emailTrend,
            'email_difference' => $emailDifference,
            'average_uptime' => $this->analytics->calculateAverageUptimeForDateRange($startDate, $endDate, $environment), // already rounded; null = nothing observed
            'current_uptime' => $this->analytics->calculateCurrentUptime($environment),
        ];
    }
}
