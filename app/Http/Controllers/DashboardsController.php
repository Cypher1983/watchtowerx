<?php

namespace App\Http\Controllers;

use App\Models\Alert;
use App\Models\EmailProcessing;
use App\Models\Error;
use App\Models\MonitoredSystem;
use App\Models\TelegramActivity;
use App\Services\MonitoredSystemServices\DashboardAnalyticsService;
use App\Services\MonitoredSystemServices\IncidentCountingService;
use Carbon\Carbon;
use Illuminate\Http\Request;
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

        $alerts = Alert::latest()->take(20)->get();

        return Inertia::render('RecentAlerts', [
            'alerts' => $alerts,
        ]);
    }

    public function telegramactivity(Request $request): Response
    {
        $this->authorize('viewAny', MonitoredSystem::class);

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
        $this->authorize('viewAny', MonitoredSystem::class);

        return Inertia::render('TelegramActivity/Show', [
            'activity' => [
                'id' => $telegramActivity->id,
                'message_text' => $telegramActivity->message_text,
                'sent_at' => $telegramActivity->sent_at,
                'formatted_sent_at' => $telegramActivity->sent_at->format('M j, Y \a\t g:i A'),
                'time_ago' => $telegramActivity->sent_at->diffForHumans(),
            ],
        ]);
    }

    public function index(Request $request): Response
    {
        set_time_limit(120);

        // Check if user can view dashboard
        if (! auth()->user()->hasPermissionTo('view dashboard')) {
            abort(403);
        }

        // Get date range from request, default to last 30 days
        $startDate = $request->get('start_date') ? Carbon::parse($request->get('start_date'))->startOfDay() : Carbon::now()->subDays(30)->startOfDay();
        $endDate = $request->get('end_date') ? Carbon::parse($request->get('end_date'))->endOfDay() : Carbon::now()->endOfDay();

        // Load monitored systems
        $systems = MonitoredSystem::where('is_active', 1)
            ->with('isp')
            ->orderBy('uptime_30d', 'asc')
            ->get()
            ->map(function ($t) {
                $t->last_checked = $t->last_checked_at
                    ? Carbon::parse($t->last_checked_at)->format('d M Y H:i')
                    : 'Never';

                return $t;
            });

        // Count incidents for each system in the last 24 hours (single bulk query)
        $start24h = now()->subDay();
        $end24h = now();
        $outagesBySystem = $this->incidentCounting->countOutagesForSystemsBulk(
            $systems->pluck('id')->all(),
            $start24h,
            $end24h
        );
        $missedBeaconsBySystem = $this->incidentCounting->countMissedBeaconsForSystemsBulk(
            $systems->pluck('id')->all(),
            now()->subDays(30),
            now()
        );

        $totalIncidents = 0;
        foreach ($systems as $system) {
            $system->status_logs_count_24h = $outagesBySystem[$system->id]['total'] ?? 0;
            $system->missed_beacons_30d = $missedBeaconsBySystem[$system->id] ?? 0;
            $totalIncidents += $system->status_logs_count_24h;
        }

        // Order systems by incidents descending
        $systems = $systems->sortByDesc('status_logs_count_24h')->values();

        $uptimeChartData = $this->analytics->getUptimeChartData($startDate, $endDate);
        $errorsPerIspChartData = $this->analytics->getErrorsPerIspChartData($startDate, $endDate);

        $emailData = EmailProcessing::orderBy('process_date')->latest('process_date')->limit(60)->get();
        $alerts = Alert::latest()->take(5)->get();
        $telegram = TelegramActivity::orderBy('sent_at', 'desc')->take(5)->get()->map(function ($t) {
            $t->time = $t->sent_at->diffForHumans();

            return $t;
        });
        $errorData = Error::latest('occurred_at')->limit(100)->get();

        // Calculate email totals for today and yesterday
        $today = Carbon::today();
        $yesterday = Carbon::yesterday();

        $todayEmailTotal = EmailProcessing::whereDate('process_date', $today)
            ->sum('emails_processed');

        $yesterdayEmailTotal = EmailProcessing::whereDate('process_date', $yesterday)
            ->sum('emails_processed');

        // Calculate if today was more or less than yesterday
        $emailTrend = 'same';
        $emailDifference = 0;
        if ($todayEmailTotal > $yesterdayEmailTotal) {
            $emailTrend = 'up';
            $emailDifference = $todayEmailTotal - $yesterdayEmailTotal;
        } elseif ($todayEmailTotal < $yesterdayEmailTotal) {
            $emailTrend = 'down';
            $emailDifference = $yesterdayEmailTotal - $todayEmailTotal;
        }

        $avgUptime = $this->analytics->calculateAverageUptimeForDateRange($startDate, $endDate);
        $currentUptime = $this->analytics->calculateCurrentUptime();

        // Count systems by status
        $onlineSystems = MonitoredSystem::where('is_active', 1)->where('is_online', 1)->count();
        $totalActiveSystems = MonitoredSystem::where('is_active', 1)->count();

        $summary = [
            'total_systems' => $systems->count(),
            'online_systems' => $onlineSystems,
            'total_active_systems' => $totalActiveSystems,
            'errors_last_24h' => $totalIncidents,
            'total_emails' => $todayEmailTotal,
            'yesterday_emails' => $yesterdayEmailTotal,
            'email_trend' => $emailTrend,
            'email_difference' => $emailDifference,
            'average_uptime' => round($avgUptime, 2),
            'current_uptime' => $currentUptime,
        ];

        return Inertia::render('Dashboard', [
            'systems' => $systems,
            'uptimeChartData' => $uptimeChartData,
            'errorsPerIspChartData' => $errorsPerIspChartData,
            'emailData' => $emailData,
            'alerts' => $alerts,
            'telegram' => $telegram,
            'summary' => $summary,
            'errorData' => $errorData,
            'dateRange' => [
                'start_date' => $startDate->format('Y-m-d'),
                'end_date' => $endDate->format('Y-m-d'),
            ],
        ]);
    }
}
