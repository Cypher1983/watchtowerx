<?php

namespace App\Http\Controllers;

use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemActiveLog;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Validator;

class MonitoredSitesController extends Controller
{
    /**
     * Display a listing of monitored sites.
     */
    public function index(Request $request)
    {
        $this->authorize('viewAny', MonitoredSystem::class);

        $search = $request->get('search');
        $perPage = $request->get('per_page', 15);

        $query = MonitoredSystem::query()
            ->with(['statusLogs' => function ($query) {
                $query->where('status', '!=', 'Up')
                      ->where('created_at', '>=', now()->subDay());
            }])
            ->when($search, function ($query, $search) {
                $query->where('name', 'like', "%{$search}%")
                      ->orWhere('url', 'like', "%{$search}%")
                      ->orWhere('notes', 'like', "%{$search}%")
                      ->orWhere('host', 'like', "%{$search}%")
                      ->orWhere('env_type', 'like', "%{$search}%");
            })
            ->orderBy('name');

        $sites = $query->paginate($perPage)->withQueryString();
        
        // Add errors count for last 24h to each site (using status logs like dashboard)
        $sites->getCollection()->transform(function ($site) {
            $site->errors_24h = $site->statusLogs->count();
            return $site;
        });

        return Inertia::render('MonitoredSites/Index', [
            'sites' => $sites,
            'filters' => [
                'search' => $search,
                'per_page' => $perPage,
            ],
        ]);
    }

    /**
     * Show the form for creating a new monitored site.
     */
    public function create()
    {
        $this->authorize('create', MonitoredSystem::class);

        return Inertia::render('MonitoredSites/Create');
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
            'host' => $request->host,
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
        }]);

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

        return Inertia::render('MonitoredSites/Edit', [
            'site' => $monitoredSite,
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
            'host' => $request->host,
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

        $callback = function() use ($sites) {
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