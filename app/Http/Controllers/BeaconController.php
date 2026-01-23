<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class BeaconController extends Controller
{
    // app/Http/Controllers/Api/BeaconController.php
    public function store(Request $request)
    {
        $server = $request->attributes->get('beacon_server');
        $data = $request->all();

        // 1. Log the stats
        $server->healthLogs()->create([
            'cpu_usage'  => $data['system']['cpu'] ?? 0,
            'ram_usage'  => $data['system']['ram'],
            'disk_usage' => $data['system']['disk'],
            'status'     => 'healthy',
            'meta_data'  => [
                'failed_jobs' => $data['workload']['failed_jobs'],
                'timestamp' => now()->toISOString(),
            ],
        ]);

        // 2. Update status and timestamp
        $server->update([
            'status' => 'Up',
            'last_beacon_at' => now()
        ]);

        return response()->json(['status' => 'signal_received']);
    }
}
