<?php

namespace App\Http\Controllers;

use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemActiveLog;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Validator;
use App\Models\EmailProcessing;
use App\Models\Alert;
use App\Models\TelegramActivity;
use App\Models\Error;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class MonitoredSitesController extends Controller
{
    public function dashboard(Request $request, $system_id = null)
    {
        $this->authorize('viewAny', MonitoredSystem::class);

        // Eager load systemLogs from the last 24 hours for each monitored site
        $systems = MonitoredSystem::where('id', $system_id)
            ->with(['errors' => function ($query) {
                $query->where('occurred_at', '>=', now()->subDay());
            }, 'isp'])
            ->get()
            ->map(function ($t) {
                $t->last_checked = Carbon::parse($t->last_checked_at)->format('d M Y H:i');
                // Add count of statusLogs from the last 24 hours
                $t->status_logs_count_24h = $t->errors->count();
                return $t;
            });

        // Get uptime data for the last 30 days for chart
        $uptimeChartData = $this->getUptimeChartData();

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

        // Calculate average uptime from active systems
        $avgUptime = MonitoredSystem::where('is_active', 1)
            ->whereNotNull('uptime_30d')
            ->avg('uptime_30d') ?? 0;

        // Count systems by status
        $onlineSystems = MonitoredSystem::where('is_active', 1)->where('is_online', 1)->count();
        $totalActiveSystems = MonitoredSystem::where('is_active', 1)->count();

        // Count errors from the last 24 hours
        $errorsLast24h = Error::where('occurred_at', '>=', now()->subDay())->count();

        $summary = [
            'total_systems' => $systems->count(),
            'online_systems' => $onlineSystems,
            'total_active_systems' => $totalActiveSystems,
            'errors_last_24h' => $errorsLast24h,
            'total_emails' => $todayEmailTotal,
            'yesterday_emails' => $yesterdayEmailTotal,
            'email_trend' => $emailTrend,
            'email_difference' => $emailDifference,
            'average_uptime' => round($avgUptime, 2),
        ];

        return Inertia::render('MonitoredSites/MonitoredSiteDashboard', [
            'systems' => $systems,
            'uptimeChartData' => $uptimeChartData,
            'emailData' => $emailData,
            'alerts' => $alerts,
            'telegramActivities' => $telegram,
            'errorData' => $errorData,
            'summary' => $summary,
        ]);
    }

    /**
     * Get uptime chart data for the last 30 days from status logs
     */
    private function getUptimeChartData(): array
    {
        $endDate = Carbon::now()->endOfDay();
        $startDate = Carbon::now()->subDays(30)->startOfDay();

        // Calculate daily uptime from status logs
        $dailyUptime = DB::table('monitored_system_status_logs')
            ->select(DB::raw('DATE(checked_at) as date, 
                COUNT(*) as total_checks,
                SUM(CASE WHEN status = "Up" THEN 1 ELSE 0 END) as up_checks'))
            ->whereBetween('checked_at', [$startDate, $endDate])
            ->groupBy(DB::raw('DATE(checked_at)'))
            ->orderBy('date')
            ->get();

        // Create arrays for chart
        $labels = [];
        $data = [];

        // Fill in daily data - only use real data, no sample/fallback data
        for ($date = $startDate->copy(); $date->lte($endDate); $date->addDay()) {
            $dateStr = $date->format('Y-m-d');
            $labels[] = $date->format('M j'); // Format: "Oct 18"

            $dayData = $dailyUptime->firstWhere('date', $dateStr);
            if ($dayData && $dayData->total_checks > 0) {
                // Convert up_checks to integer in case it's a string
                $upChecks = (int) $dayData->up_checks;
                $totalChecks = (int) $dayData->total_checks;
                $uptimePercent = ($upChecks / $totalChecks) * 100;
                $data[] = round($uptimePercent, 2);
            } else {
                // No data for this day - show null to create gaps in the line
                // No data for this day - show 0 baseline
                $data[] = 0;
                $validData[] = 0; // Ensure 0 is included for min/max calculation
            }
        }

        // Calculate min and max for chart scaling (filter out null values)
        $validData = array_filter($data, function ($value) {
            return $value !== null;
        });
        $nonZeroData = array_filter($validData, function ($value) {
            return $value > -1;
        });

        $minUptime = !empty($nonZeroData) ? min($nonZeroData) : 0;
        $maxUptime = 100;
        // $maxUptime = !empty($validData) ? max($validData) : 100;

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

    /**
     * Display a listing of monitored sites.
     */
    public function index(Request $request)
    {
        $this->authorize('viewAny', MonitoredSystem::class);

        $sites = MonitoredSystem::withTrashed()
            ->with(['errors' => function ($query) {
                $query->where('occurred_at', '>=', now()->subDay());
            }, 'isp'])
            ->orderBy('name')
            ->get()
            ->transform(function ($site) {
                $site->errors_24h = $site->errors->count();
                return $site;
            });

        return Inertia::render('MonitoredSites/Index', [
            'sites' => $sites,
        ]);
    }

    /**
     * Show the form for creating a new monitored site.
     */
    public function create()
    {
        $this->authorize('create', MonitoredSystem::class);

        $isps = \App\Models\Isp::active()->orderBy('name')->get(['id', 'name', 'code']);

        return Inertia::render('MonitoredSites/Create', [
            'isps' => $isps,
        ]);
    }

    /**
     * Store a newly created monitored site in storage.
     */
    public function store(Request $request)
    {
        $this->authorize('create', MonitoredSystem::class);

        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'url' => 'required|url|unique:monitored_systems,url',
            'isp_id' => 'required|exists:isps,id',
            'notes' => 'nullable|string|max:255',
            'is_active' => 'boolean',
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        MonitoredSystem::create([
            'name' => $request->name,
            'url' => $request->url,
            'type' => 'Website',
            'notes' => $request->notes,
            'is_active' => $request->boolean('is_active', true),
            'status' => 'Up',
            'is_online' => true,
            'consecutive_failures' => 0,
            'isp_id' => $request->isp_id,
            'env_type' => $request->type,
        ]);

        return redirect()->route('monitored-sites.index')
            ->with('message', 'Monitored site created successfully.');
    }

    /**
     * Display the specified monitored site.
     */
    public function show($monitoredSite)
    {
        if (is_numeric($monitoredSite)) {
            $monitoredSite = MonitoredSystem::findOrFail($monitoredSite);
        }

        $this->authorize('view', $monitoredSite);

        $monitoredSite->load(['uptimeLogs' => function ($query) {
            $query->orderBy('created_at', 'desc')->limit(100);
        }, 'alerts' => function ($query) {
            $query->orderBy('created_at', 'desc')->limit(20);
        }, 'statusLogs' => function ($query) {
            $query->where('status', '!=', 'Up')
                ->where('created_at', '>=', now()->subDay())
                ->orderBy('created_at', 'desc');
        }, 'isp']);

        // Add errors count for last 24h (using status logs like dashboard)
        $monitoredSite->errors_24h = $monitoredSite->statusLogs->count();

        return Inertia::render('MonitoredSites/Show', [
            'site' => $monitoredSite,
        ]);
    }

    /**
     * Show the form for editing the specified monitored site.
     */
    public function edit($monitoredSite)
    {
        if (is_numeric($monitoredSite)) {
            $monitoredSite = MonitoredSystem::findOrFail($monitoredSite);
        }

        $this->authorize('update', $monitoredSite);

        $isps = \App\Models\Isp::active()->orderBy('name')->get(['id', 'name', 'code']);

        return Inertia::render('MonitoredSites/Edit', [
            'site' => $monitoredSite,
            'isps' => $isps,
        ]);
    }

    /**
     * Update the specified monitored site in storage.
     */
    public function update(Request $request, $monitoredSite)
    {
        // Handle route model binding manually if needed
        if (is_numeric($monitoredSite)) {
            $monitoredSite = MonitoredSystem::findOrFail($monitoredSite);
        }

        $this->authorize('update', $monitoredSite);

        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'url' => ['required', 'url', Rule::unique('monitored_systems', 'url')->ignore($monitoredSite->id)],
            'isp_id' => 'required|exists:isps,id',
            'notes' => 'nullable|string|max:255',
            'is_active' => 'boolean',
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        $monitoredSite->update([
            'name' => $request->name,
            'url' => $request->url,
            'type' => 'Website',
            'notes' => $request->notes,
            'is_active' => $request->boolean('is_active'),
            'isp_id' => $request->isp_id,
            'env_type' => $request->type,
        ]);

        return redirect()->route('monitored-sites.index')
            ->with('message', 'Monitored site updated successfully.');
    }

    /**
     * Remove the specified monitored site from storage.
     */
    public function destroy($monitoredSite)
    {
        if (is_numeric($monitoredSite)) {
            $monitoredSite = MonitoredSystem::findOrFail($monitoredSite);
        }

        $this->authorize('delete', $monitoredSite);

        // Delete related records first
        $monitoredSite->uptimeLogs()->delete();
        $monitoredSite->alerts()->delete();

        // Delete the monitored site
        $monitoredSite->delete();

        return redirect()->route('monitored-sites.index')
            ->with('message', 'Monitored site deleted successfully.');
    }

    /**
     * Restore the specified soft deleted monitored site.
     */
    public function restore($monitoredSiteId)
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
    public function forceDelete($monitoredSiteId)
    {
        $monitoredSite = MonitoredSystem::withTrashed()->findOrFail($monitoredSiteId);

        $this->authorize('forceDelete', $monitoredSite);

        // Force delete the monitored site (database will handle cascade deletions)
        $monitoredSite->forceDelete();

        return redirect()->route('monitored-sites.index')
            ->with('message', 'Monitored site permanently deleted successfully.');
    }

    /**
     * Toggle the active status of a monitored site.
     */
    public function toggleActive($monitoredSite)
    {
        if (is_numeric($monitoredSite)) {
            $monitoredSite = MonitoredSystem::findOrFail($monitoredSite);
        }

        $this->authorize('toggleActive', $monitoredSite);

        $monitoredSite->update([
            'is_active' => !$monitoredSite->is_active,
        ]);

        MonitoredSystemActiveLog::create([
            'system_id' => $monitoredSite->id,
            'changed_at' => now(),
            'is_active' => $monitoredSite->is_active,
        ]);

        $status = $monitoredSite->is_active ? 'activated' : 'deactivated';

        return back()->with('message', "Monitored site {$status} successfully.");
    }

    /**
     * Export monitored sites to CSV.
     */
    public function export(Request $request)
    {
        $this->authorize('viewAny', MonitoredSystem::class);

        $search = $request->get('search');

        $query = MonitoredSystem::query()
            ->with(['statusLogs' => function ($query) {
                $query->where('status', '!=', 'Up')
                    ->where('created_at', '>=', now()->subDay());
            }])
            ->when($search, function ($query, $search) {
                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('url', 'like', "%{$search}%")
                    ->orWhere('notes', 'like', "%{$search}%");
            })
            ->orderBy('name');

        $sites = $query->get()->transform(function ($site) {
            $site->errors_24h = $site->statusLogs->count();
            return $site;
        });

        $filename = 'monitored_sites_export_' . now()->format('Y_m_d_H_i_s') . '.csv';

        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ];

        $callback = function () use ($sites) {
            $file = fopen('php://output', 'w');

            // CSV headers
            fputcsv($file, [
                'ID',
                'Name',
                'URL',
                'Type',
                'Status',
                'Active',
                'Online',
                'Uptime (30d)',
                'Errors (24h)',
                'Notes',
                'Last Checked',
                'Last Downtime',
                'Consecutive Failures',
                'Average Response Time (ms)',
                'Created At'
            ]);

            foreach ($sites as $site) {
                fputcsv($file, [
                    $site->id,
                    $site->name,
                    $site->url,
                    $site->type,
                    $site->status,
                    $site->is_active ? 'Yes' : 'No',
                    $site->is_online ? 'Yes' : 'No',
                    $site->uptime_30d ? number_format($site->uptime_30d, 2) . '%' : 'N/A',
                    $site->errors_24h ?? 0,
                    $site->notes,
                    $site->last_checked_at ? $site->last_checked_at->format('Y-m-d H:i:s') : 'Never',
                    $site->last_downtime_at ? $site->last_downtime_at->format('Y-m-d H:i:s') : 'Never',
                    $site->consecutive_failures,
                    $site->response_times ? number_format($site->averageResponseTime(), 2) : 'N/A',
                    $site->created_at->format('Y-m-d H:i:s'),
                ]);
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }
}
