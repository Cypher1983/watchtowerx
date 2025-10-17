<?php

use App\Http\Controllers\DashboardsController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Models\MonitoredSystem;

Route::get('/dashboard-data', function (Request $request) {
    $systems = MonitoredSystem::all();
    $summary = [
        'total_systems' => $systems->count(),
        'total_alerts' => 0, // You can implement proper counting
        'total_emails' => 0, // You can implement proper counting
        'average_uptime' => $systems->avg('uptime_30d') ?? 0,
    ];
    
    return response()->json([
        'systems' => $systems,
        'summary' => $summary
    ]);
});