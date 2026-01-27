<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class BeaconController extends Controller
{
    // app/Http/Controllers/Api/BeaconController.php
    public function store(Request $request)
    {
        $server = $request->attributes->get('beacon_server');

        if (!$server) {
            return response()->json(['message' => 'Beacon server not found'], 404);
        }

        // Validate the incoming data
        try {
            $request->validate([
                'system.ram' => 'required|numeric|min:0|max:100',
                'system.disk' => 'required|numeric|min:0|max:100',
                'system.cpu' => 'nullable|numeric|min:0|max:100',
                'workload.failed_jobs' => 'nullable|integer|min:0',
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'message' => 'Invalid data format',
                'errors' => $e->errors()
            ], 422);
        }

        $data = $request->all();

        try {
            // 1. Log the stats
            $server->healthLogs()->create([
                'cpu_usage'  => $data['system']['cpu'] ?? 0,
                'ram_usage'  => $data['system']['ram'],
                'disk_usage' => $data['system']['disk'],
                'status'     => 'healthy',
                'meta_data'  => [
                    'failed_jobs' => $data['workload']['failed_jobs'] ?? 0,
                    'timestamp' => now()->toISOString(),
                ],
            ]);

            // 2. Update status and timestamp
            $server->update([
                'status' => 'Up',
                'last_beacon_at' => now()
            ]);

            return response()->json(['status' => 'signal_received']);
        } catch (Exception $e) {
            // Log the error for debugging
            \Log::error('Beacon data processing failed', [
                'server_id' => $server->id,
                'error' => $e->getMessage(),
                'data' => $data
            ]);

            return response()->json([
                'message' => 'Failed to process beacon data',
                'error' => 'Internal server error'
            ], 500);
        }
    }
}
