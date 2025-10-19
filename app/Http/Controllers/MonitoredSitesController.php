<?php

namespace App\Http\Controllers;

use App\Models\MonitoredSystem;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Validator;

class MonitoredSitesController extends Controller
{
    /**
     * Display a listing of monitored sites.
     */
    public function index()
    {
        $this->authorize('viewAny', MonitoredSystem::class);

        $sites = MonitoredSystem::orderBy('name')
            ->paginate(15)
            ->withQueryString();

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
        ]);

        return redirect()->route('monitored-sites.index')
            ->with('message', 'Monitored site created successfully.');
    }

    /**
     * Display the specified monitored site.
     */
    public function show(MonitoredSystem $monitoredSite)
    {
        $this->authorize('view', $monitoredSite);

        $monitoredSite->load(['uptimeLogs' => function ($query) {
            $query->orderBy('created_at', 'desc')->limit(100);
        }, 'alerts' => function ($query) {
            $query->orderBy('created_at', 'desc')->limit(20);
        }]);

        return Inertia::render('MonitoredSites/Show', [
            'site' => $monitoredSite,
        ]);
    }

    /**
     * Show the form for editing the specified monitored site.
     */
    public function edit(MonitoredSystem $monitoredSite)
    {
        $this->authorize('update', $monitoredSite);

        return Inertia::render('MonitoredSites/Edit', [
            'site' => $monitoredSite,
        ]);
    }

    /**
     * Update the specified monitored site in storage.
     */
    public function update(Request $request, MonitoredSystem $monitoredSite)
    {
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
        ]);

        return redirect()->route('monitored-sites.index')
            ->with('message', 'Monitored site updated successfully.');
    }

    /**
     * Remove the specified monitored site from storage.
     */
    public function destroy(MonitoredSystem $monitoredSite)
    {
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
    public function toggleActive(MonitoredSystem $monitoredSite)
    {
        $this->authorize('toggleActive', $monitoredSite);

        $monitoredSite->update([
            'is_active' => !$monitoredSite->is_active,
        ]);

        $status = $monitoredSite->is_active ? 'activated' : 'deactivated';

        return back()->with('message', "Monitored site {$status} successfully.");
    }
}