<?php

namespace App\Http\Controllers;

use Illuminate\View\View;
use App\Models\Alert;
use App\Models\UptimeLog;
use Illuminate\Http\Request;
use App\Models\EmailProcessing;
use App\Models\MonitoredSystem;
use App\Models\TelegramActivity;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Models\Error;
use Carbon\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class DashboardsController extends Controller
{

    public function recentalerts(): Response
    {
        $this->authorize('viewAny', Alert::class);

        $alerts = Alert::latest()->take(20)->get();
        return Inertia::render('RecentAlerts', [
            'alerts' => $alerts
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
            ]
        ]);
    }

    /**
     * Get errors per ISP chart data for active monitored sites within the date range
     */
    private function getErrorsPerIspChartData(Carbon $startDate, Carbon $endDate): array
    {
        Log::info('getErrorsPerIspChartData called', [
            'start' => $startDate->toDateTimeString(),
            'end' => $endDate->toDateTimeString(),
        ]);

        // Get downtime incidents from the specified date range for active monitored systems, grouped by ISP
        $statusLogs = DB::table('monitored_system_status_logs')
            ->join('monitored_systems', 'monitored_system_status_logs.monitored_system_id', '=', 'monitored_systems.id')
            ->join('isps', 'monitored_systems.isp_id', '=', 'isps.id')
            ->where('monitored_systems.is_active', true)
            ->where('isps.is_active', true)
            ->where('monitored_system_status_logs.checked_at', '>=', $startDate)
            ->where('monitored_system_status_logs.checked_at', '<=', $endDate)
            ->orderBy('monitored_system_status_logs.monitored_system_id')
            ->orderBy('monitored_system_status_logs.checked_at')
            ->select(
                'isps.name as isp_name',
                'isps.code as isp_code',
                'monitored_system_status_logs.monitored_system_id',
                'monitored_system_status_logs.status'
            )
            ->get();

        // Count downtime incidents per ISP
        $ispIncidents = [];
        $previousStatuses = [];

        foreach ($statusLogs as $log) {
            $systemId = $log->monitored_system_id;
            $ispCode = $log->isp_code;
            $currentStatus = $log->status;

            if (!isset($ispIncidents[$ispCode])) {
                $ispIncidents[$ispCode] = [
                    'isp_name' => $log->isp_name,
                    'isp_code' => $ispCode,
                    'incident_count' => 0
                ];
            }

            if (isset($previousStatuses[$systemId]) && $previousStatuses[$systemId] === 'Up' && $currentStatus === 'Down') {
                $ispIncidents[$ispCode]['incident_count']++;
            }

            $previousStatuses[$systemId] = $currentStatus;
        }

        // Convert to collection for sorting
        $ispErrors = collect(array_values($ispIncidents))->sortByDesc('incident_count');

        // Prepare data for horizontal bar chart
        $labels = [];
        $data = [];

        foreach ($ispErrors as $ispError) {
            $labels[] = $ispError['isp_code'];
            $data[] = (int) $ispError['incident_count'];
        }

        return [
            'labels' => $labels,
            'datasets' => [
                [
                    'label' => 'Incidents',
                    'data' => $data,
                    'backgroundColor' => 'rgba(255, 123, 123, 0.8)',
                    'borderColor' => 'rgba(255, 123, 123, 1)',
                    'borderWidth' => 1,
                    'borderRadius' => 4,
                ]
            ]
        ];
    }

    /**
     * Count downtime incidents for a specific system within a date range
     */
    private function countIncidentsForSystem(int $systemId, Carbon $startDate, Carbon $endDate): int
    {
        $statusLogs = DB::table('monitored_system_status_logs')
            ->where('monitored_system_id', $systemId)
            ->whereBetween('checked_at', [$startDate, $endDate])
            ->orderBy('checked_at')
            ->pluck('status');

        $incidentCount = 0;
        $previousStatus = null;

        foreach ($statusLogs as $status) {
            if ($previousStatus === 'Up' && $status === 'Down') {
                $incidentCount++;
            }
            $previousStatus = $status;
        }

        return $incidentCount;
    }

    /**
     * Calculate current uptime for today across all active systems
     * Uses time-based calculation for accuracy (not check-based)
     */
    private function calculateCurrentUptime(): float
    {
        $today = Carbon::today();
        $now = Carbon::now();

        $systems = MonitoredSystem::where('is_active', 1)->get();

        if ($systems->isEmpty()) {
            return 0;
        }

        $totalUptime = 0;
        $systemCount = 0;
        $totalSeconds = $today->diffInSeconds($now);

        foreach ($systems as $system) {
            // Get all logs for this system from start of today to now
            $logs = DB::table('monitored_system_status_logs')
                ->where('monitored_system_id', $system->id)
                ->whereBetween('checked_at', [$today, $now])
                ->orderBy('checked_at')
                ->get(['status', 'checked_at']);

            $upSeconds = 0;

            if ($logs->isEmpty()) {
                // No logs today - check if system had any previous status
                $previousLog = DB::table('monitored_system_status_logs')
                    ->where('monitored_system_id', $system->id)
                    ->where('checked_at', '<', $today)
                    ->orderBy('checked_at', 'desc')
                    ->first(['status', 'checked_at']);

                // If system was up before today and had no logs, assume it stayed up
                if ($previousLog && $previousLog->status === 'Up') {
                    $upSeconds = $totalSeconds; // Full uptime so far today
                }
                // Otherwise upSeconds stays 0 (down all day or no data yet)
            } else {
                // Get the status before today started
                $previousLog = DB::table('monitored_system_status_logs')
                    ->where('monitored_system_id', $system->id)
                    ->where('checked_at', '<', $today)
                    ->orderBy('checked_at', 'desc')
                    ->first(['status', 'checked_at']);

                // If first log is after today started, calculate initial period
                $firstLog = $logs->first();
                $firstCheckTime = Carbon::parse($firstLog->checked_at);

                if ($firstCheckTime->isAfter($today)) {
                    $initialSeconds = $today->diffInSeconds($firstCheckTime);
                    if ($previousLog && $previousLog->status === 'Up') {
                        $upSeconds += $initialSeconds;
                    }
                }

                // Calculate time between consecutive checks
                for ($i = 0; $i < $logs->count() - 1; $i++) {
                    $current = $logs[$i];
                    $next = $logs[$i + 1];
                    $currentTime = Carbon::parse($current->checked_at);
                    $nextTime = Carbon::parse($next->checked_at);
                    $interval = $currentTime->diffInSeconds($nextTime);

                    if ($current->status === 'Up') {
                        $upSeconds += $interval;
                    }
                }

                // Add time from last check to now
                $lastLog = $logs->last();
                $lastCheckTime = Carbon::parse($lastLog->checked_at);
                $lastInterval = $lastCheckTime->diffInSeconds($now);

                if ($lastLog->status === 'Up') {
                    $upSeconds += $lastInterval;
                }
            }

            // Calculate percentage for this system
            $uptimePercent = ($upSeconds / $totalSeconds) * 100;
            $totalUptime += $uptimePercent;
            $systemCount++;
        }

        return $systemCount > 0 ? round($totalUptime / $systemCount, 2) : 0;
    }

    /**
     * Calculate average uptime across all active systems for the date range
     * Uses time-based calculation for accuracy (not check-based)
     */
    private function calculateAverageUptimeForDateRange(Carbon $startDate, Carbon $endDate): float
    {
        $systems = MonitoredSystem::where('is_active', 1)->get();

        if ($systems->isEmpty()) {
            return 0;
        }

        $totalUptime = 0;
        $systemCount = 0;
        $totalSeconds = $startDate->diffInSeconds($endDate);

        foreach ($systems as $system) {
            // Get all logs for this system within the date range
            $logs = DB::table('monitored_system_status_logs')
                ->where('monitored_system_id', $system->id)
                ->whereBetween('checked_at', [$startDate, $endDate])
                ->orderBy('checked_at')
                ->get(['status', 'checked_at']);

            if ($logs->isEmpty()) {
                continue;
            }

            $upSeconds = 0;

            // Get the status before the start date
            $previousLog = DB::table('monitored_system_status_logs')
                ->where('monitored_system_id', $system->id)
                ->where('checked_at', '<', $startDate)
                ->orderBy('checked_at', 'desc')
                ->first(['status', 'checked_at']);

            // If first log is after range start, calculate initial period
            $firstLog = $logs->first();
            $firstCheckTime = Carbon::parse($firstLog->checked_at);

            if ($firstCheckTime->isAfter($startDate)) {
                $initialSeconds = $startDate->diffInSeconds($firstCheckTime);
                if ($previousLog && $previousLog->status === 'Up') {
                    $upSeconds += $initialSeconds;
                }
            }

            // Calculate time between consecutive checks
            for ($i = 0; $i < $logs->count() - 1; $i++) {
                $current = $logs[$i];
                $next = $logs[$i + 1];
                $currentTime = Carbon::parse($current->checked_at);
                $nextTime = Carbon::parse($next->checked_at);
                $interval = $currentTime->diffInSeconds($nextTime);

                if ($current->status === 'Up') {
                    $upSeconds += $interval;
                }
            }

            // Add time from last check to end date
            $lastLog = $logs->last();
            $lastCheckTime = Carbon::parse($lastLog->checked_at);
            $lastInterval = $lastCheckTime->diffInSeconds($endDate);

            if ($lastLog->status === 'Up') {
                $upSeconds += $lastInterval;
            }

            // Calculate percentage for this system
            $uptimePercent = ($upSeconds / $totalSeconds) * 100;
            $totalUptime += $uptimePercent;
            $systemCount++;
        }

        return $systemCount > 0 ? round($totalUptime / $systemCount, 2) : 0;
    }

    /**
     * Get uptime chart data for the specified date range from status logs
     * Uses time-based calculation for accuracy (not check-based)
     * Calculates average uptime across all active systems per day
     */
    private function getUptimeChartData(Carbon $startDate, Carbon $endDate): array
    {
        // Create arrays for chart
        $labels = [];
        $data = [];

        $systems = MonitoredSystem::where('is_active', 1)->pluck('id');

        // Calculate average uptime across systems for each day
        for ($date = $startDate->copy()->startOfDay(); $date->format('Y-m-d') <= $endDate->format('Y-m-d'); $date->addDay()) {
            $dateStr = $date->format('Y-m-d');
            $labels[] = $date->format('M j'); // Format: "Oct 18"

            $dayStart = $date->copy()->startOfDay();

            // For today, only calculate up to now, not end of day
            $isToday = $date->isToday();
            $dayEnd = $isToday ? Carbon::now() : $date->copy()->endOfDay();
            $totalSeconds = $dayStart->diffInSeconds($dayEnd);

            $systemUptimes = [];

            // Calculate uptime for each system on this day
            foreach ($systems as $systemId) {
                // Get all logs for this system on this day
                $logs = DB::table('monitored_system_status_logs')
                    ->where('monitored_system_id', $systemId)
                    ->whereBetween('checked_at', [$dayStart, $dayEnd])
                    ->orderBy('checked_at')
                    ->get(['status', 'checked_at']);

                $upSeconds = 0;

                if ($logs->isEmpty()) {
                    // No logs for this day - check if system had any previous status
                    $previousLog = DB::table('monitored_system_status_logs')
                        ->where('monitored_system_id', $systemId)
                        ->where('checked_at', '<', $dayStart)
                        ->orderBy('checked_at', 'desc')
                        ->first(['status', 'checked_at']);

                    // If system was up before this day and had no logs, assume it stayed up
                    if ($previousLog && $previousLog->status === 'Up') {
                        $upSeconds = $totalSeconds; // Full day uptime
                    }
                    // Otherwise upSeconds stays 0 (down all day or no data yet)
                } else {
                    // Get the status before this day starts
                    $previousLog = DB::table('monitored_system_status_logs')
                        ->where('monitored_system_id', $systemId)
                        ->where('checked_at', '<', $dayStart)
                        ->orderBy('checked_at', 'desc')
                        ->first(['status', 'checked_at']);

                    // If first log is after day start, calculate initial period
                    $firstLog = $logs->first();
                    $firstCheckTime = Carbon::parse($firstLog->checked_at);

                    if ($firstCheckTime->isAfter($dayStart)) {
                        $initialSeconds = $dayStart->diffInSeconds($firstCheckTime);
                        if ($previousLog && $previousLog->status === 'Up') {
                            $upSeconds += $initialSeconds;
                        }
                    }

                    // Calculate time between consecutive checks within this day
                    for ($i = 0; $i < $logs->count() - 1; $i++) {
                        $current = $logs[$i];
                        $next = $logs[$i + 1];
                        $currentTime = Carbon::parse($current->checked_at);
                        $nextTime = Carbon::parse($next->checked_at);
                        $interval = $currentTime->diffInSeconds($nextTime);

                        if ($current->status === 'Up') {
                            $upSeconds += $interval;
                        }
                    }

                    // Add time from last check to day end
                    $lastLog = $logs->last();
                    $lastCheckTime = Carbon::parse($lastLog->checked_at);
                    $lastInterval = $lastCheckTime->diffInSeconds($dayEnd);

                    if ($lastLog->status === 'Up') {
                        $upSeconds += $lastInterval;
                    }
                }

                // Calculate percentage for this system on this day
                $systemUptimes[] = ($upSeconds / $totalSeconds) * 100;
            }

            // Average the uptime across all systems for this day
            if (!empty($systemUptimes)) {
                $avgUptimeForDay = array_sum($systemUptimes) / count($systemUptimes);
                $data[] = round($avgUptimeForDay, 2);
            } else {
                $data[] = 0;
            }
        }

        // Calculate min and max for chart scaling
        $validData = array_filter($data, function ($value) {
            return $value !== null && $value > 0;
        });

        $minUptime = !empty($validData) ? min($validData) : 0;
        $maxUptime = 100;

        // Adjust min for better visualization (add some padding)
        $minUptime = max(0, $minUptime - 2);

        return [
            'labels' => $labels,
            'datasets' => [
                [
                    'data' => $data,
                    'fill' => false,
                    'tension' => 0.3,
                    'pointRadius' => 4,
                    'borderColor' => 'rgba(21, 68, 210, 1)',
                    'pointBackgroundColor' => 'rgba(84, 182, 218, 1)',
                ]
            ],
            'minUptime' => $minUptime,
            'maxUptime' => $maxUptime
        ];
    }

    public function index(Request $request): Response
    {
        // Check if user can view dashboard
        if (!auth()->user()->hasPermissionTo('view dashboard')) {
            abort(403);
        }

        // Get date range from request, default to last 30 days
        $startDate = $request->get('start_date') ? Carbon::parse($request->get('start_date'))->startOfDay() : Carbon::now()->subDays(30)->startOfDay();
        $endDate = $request->get('end_date') ? Carbon::parse($request->get('end_date'))->endOfDay() : Carbon::now()->endOfDay();

        Log::info('Dashboard date range', [
            'request_start' => $request->get('start_date'),
            'request_end' => $request->get('end_date'),
            'parsed_start' => $startDate->toDateTimeString(),
            'parsed_end' => $endDate->toDateTimeString(),
        ]);

        // Load monitored systems
        $systems = MonitoredSystem::where('is_active', 1)
            ->with('isp')
            ->orderBy('uptime_30d', 'asc')
            ->get()
            ->map(function ($t) {
                $t->last_checked = Carbon::parse($t->last_checked_at)->format('d M Y H:i');
                return $t;
            });

        // Count incidents for each system in the last 24 hours
        $start24h = now()->subDay();
        $end24h = now();
        $totalIncidents = 0;
        foreach ($systems as $system) {
            $incidents = $this->countIncidentsForSystem($system->id, $start24h, $end24h);
            $system->status_logs_count_24h = $incidents;
            $totalIncidents += $incidents;
        }

        // Get uptime data for the specified date range
        $uptimeChartData = $this->getUptimeChartData($startDate, $endDate);

        // Get errors per ISP data for the specified date range
        $errorsPerIspChartData = $this->getErrorsPerIspChartData($startDate, $endDate);

        $emailData = EmailProcessing::orderBy('process_date')->get();
        $alerts = Alert::latest()->take(5)->get();
        $telegram = TelegramActivity::orderBy('sent_at', 'desc')->take(5)->get()->map(function ($t) {
            $t->time = $t->sent_at->diffForHumans();
            return $t;
        });
        $errorData = Error::orderby('occurred_at')->get();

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

        // Calculate average uptime from active systems using time-based calculation for the selected date range
        $avgUptime = $this->calculateAverageUptimeForDateRange($startDate, $endDate);

        // Calculate current uptime for today
        $currentUptime = $this->calculateCurrentUptime();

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
