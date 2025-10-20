<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MonitoredSystem;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class ApiMonitoredSystemController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(): JsonResponse
    {
        $this->authorize('viewAny', MonitoredSystem::class);

        $systems = MonitoredSystem::orderBy('name')->get();

        return response()->json([
            'success' => true,
            'data' => $systems,
            'message' => 'Monitored systems retrieved successfully'
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', MonitoredSystem::class);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'url' => 'required|url|unique:monitored_systems,url',
            'notes' => 'nullable|string|max:255',
            'is_active' => 'boolean',
        ]);

        $system = MonitoredSystem::create([
            'name' => $validated['name'],
            'url' => $validated['url'],
            'type' => 'Website',
            'notes' => $validated['notes'] ?? null,
            'is_active' => $validated['is_active'] ?? true,
            'status' => 'Up',
            'is_online' => true,
            'consecutive_failures' => 0,
        ]);

        return response()->json([
            'success' => true,
            'data' => $system,
            'message' => 'Monitored system created successfully'
        ], 201);
    }

    /**
     * Display the specified resource.
     */
    public function show($monitoredSystem): JsonResponse
    {
        // Manual route model binding resolution
        if (is_numeric($monitoredSystem)) {
            $monitoredSystem = MonitoredSystem::findOrFail($monitoredSystem);
        }
        
        $this->authorize('view', $monitoredSystem);

        $monitoredSystem->load(['uptimeLogs' => function ($query) {
            $query->orderBy('created_at', 'desc')->limit(50);
        }, 'alerts' => function ($query) {
            $query->orderBy('created_at', 'desc')->limit(10);
        }]);

        return response()->json([
            'success' => true,
            'data' => $monitoredSystem,
            'message' => 'Monitored system retrieved successfully'
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, $monitoredSystem): JsonResponse
    {
        // Manual route model binding resolution
        if (is_numeric($monitoredSystem)) {
            $monitoredSystem = MonitoredSystem::findOrFail($monitoredSystem);
        }
        
        $this->authorize('update', $monitoredSystem);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'url' => 'required|url|unique:monitored_systems,url,' . $monitoredSystem->id,
            'notes' => 'nullable|string|max:255',
            'is_active' => 'boolean',
        ]);

        $monitoredSystem->update($validated);

        return response()->json([
            'success' => true,
            'data' => $monitoredSystem,
            'message' => 'Monitored system updated successfully'
        ]);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy($monitoredSystem): JsonResponse
    {
        // Manual route model binding resolution
        if (is_numeric($monitoredSystem)) {
            $monitoredSystem = MonitoredSystem::findOrFail($monitoredSystem);
        }
        
        $this->authorize('delete', $monitoredSystem);

        // Delete related records first
        $monitoredSystem->uptimeLogs()->delete();
        $monitoredSystem->alerts()->delete();
        
        // Delete the monitored system
        $monitoredSystem->delete();

        return response()->json([
            'success' => true,
            'message' => 'Monitored system deleted successfully'
        ]);
    }
}
