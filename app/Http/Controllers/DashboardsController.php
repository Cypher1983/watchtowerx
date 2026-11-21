<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\DashboardRangeRequest;
use App\Models\Alert;
use App\Models\EmailProcessing;
use App\Models\MonitoredSystem;
use App\Models\TelegramActivity;
use App\Services\MonitoredSystemServices\DashboardAnalyticsService;
use App\Services\MonitoredSystemServices\IncidentCountingService;
use App\Services\SystemServices\TimezoneService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class DashboardsController extends Controller
{
    public function __construct(
        private readonly IncidentCountingService $incidentCounting,
        private readonly DashboardAnalyticsService $analytics,
    ) {}

    public function recentalerts(): Response
    {
        $this->authorize('viewAny', Alert::class);

        $alerts = Alert::with('system:id,name')->latest()->take(20)->get();

        return Inertia::render('RecentAlerts', [
            'alerts' => $alerts,
        ]);
    }

    public function telegramactivity(Request $request): Response
    {
        $this->authorize('viewAny', TelegramActivity::class);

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
        $this->authorize('view', $telegramActivity);

        return Inertia::render('TelegramActivity/Show', [
            'activity' => [
                'id' => $telegramActivity->id,
                'message_text' => $telegramActivity->message_text,
                'sent_at' => $telegramActivity->sent_at,
                'formatted_sent_at' => $telegramActivity->sent_at->format(TimezoneService::DISPLAY_DATETIME),
                'time_ago' => $telegramActivity->sent_at->diffForHumans(),
            ],
        ]);
    }

    public function index(DashboardRangeRequest $request): Response
    {
        set_time_limit(120);

        Gate::authorize('view-dashboard');

        // Validated and capped range; defaults to the last 30 days.
        $endDate = $request->endDate(Carbon::now());
        $startDate = $request->startDate($endDate);

        // Shared by the systems list and the summary; loaded at most once per request.
        $systems = null;
        $loadSystems = function () use (&$systems): Collection {
            return $systems ??= $this->activeSystemsWithIncidents();
        };

        // Every prop is a closure, so a partial reload (e.g. the 30-second refresh)
        // only computes the props it asks for. The charts are the slowest part, so
        // they load in a second request once the page is on screen.
        return Inertia::render('Dashboard', [
            'systems' => fn () => $loadSystems(),
            'uptimeChartData' => Inertia::defer(fn () => $this->analytics->getUptimeChartData($startDate, $endDate), 'charts'),
            'errorsPerIspChartData' => Inertia::defer(fn () => $this->analytics->getErrorsPerIspChartData($startDate, $endDate), 'charts'),
            'alerts' => fn () => Alert::latest()->take(5)->get(),
            'telegram' => fn () => TelegramActivity::orderBy('sent_at', 'desc')->take(5)->get()->map(function ($t) {
                $t->time = $t->sent_at->diffForHumans();

                return $t;
            }),
            'summary' => fn () => $this->summary($loadSystems(), $startDate, $endDate),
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
    private function activeSystemsWithIncidents(): Collection
    {
        $systems = MonitoredSystem::where('is_active', 1)
            ->with('isp')
            ->orderBy('uptime_30d', 'asc')
            ->get()
            ->map(function ($t) {
                $t->last_checked = $t->last_checked_at
                    ? Carbon::parse($t->last_checked_at)->format(TimezoneService::DISPLAY_DATETIME)
                    : 'Never';

                return $t;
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

        return $systems->sortByDesc('status_logs_count_24h')->values();
    }

    /**
     * The summary cards: system counts, incidents, email volume and uptime.
     *
     * @param  Collection<int, MonitoredSystem>  $systems
     * @return array<string, mixed>
     */
    private function summary(Collection $systems, Carbon $startDate, Carbon $endDate): array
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
            'online_systems' => MonitoredSystem::where('is_active', 1)->where('is_online', 1)->count(),
            'total_active_systems' => MonitoredSystem::where('is_active', 1)->count(),
            'errors_last_24h' => $systems->sum('status_logs_count_24h'),
            'total_emails' => $todayEmailTotal,
            'yesterday_emails' => $yesterdayEmailTotal,
            'email_trend' => $emailTrend,
            'email_difference' => $emailDifference,
            'average_uptime' => $this->analytics->calculateAverageUptimeForDateRange($startDate, $endDate), // already rounded; null = nothing observed
            'current_uptime' => $this->analytics->calculateCurrentUptime(),
        ];
    }
}
