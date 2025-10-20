<?php

use App\Http\Controllers\Api\ApiMonitoredSystemController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Public API routes (no authentication required)
Route::get('/health', function () {
    return response()->json(['status' => 'ok', 'timestamp' => now()]);
});

// Protected API routes (require authentication)
Route::middleware(['auth:sanctum'])->group(function () {
    // User information
    Route::get('/user', function (Request $request) {
        $user = $request->user();
        
        if (!$user) {
            return response()->json([
                'message' => 'Unauthenticated.'
            ], 401);
        }
        
        return response()->json([
            'success' => true,
            'data' => [
                'user' => $user,
                'permissions' => $user->getAllPermissions()->pluck('name'),
                'roles' => $user->getRoleNames(),
            ]
        ]);
    });

    // Monitored Systems API
    Route::apiResource('monitored-systems', ApiMonitoredSystemController::class);
    
    // Toggle active status for monitored systems
    Route::patch('/monitored-systems/{monitoredSystem}/toggle-active', function ($monitoredSystem, Request $request) {
        // Manual route model binding resolution
        if (is_numeric($monitoredSystem)) {
            $monitoredSystem = \App\Models\MonitoredSystem::findOrFail($monitoredSystem);
        }
        
        // Check authorization
        if (!$request->user()->can('update', $monitoredSystem)) {
            return response()->json(['message' => 'Forbidden'], 403);
        }
        
        $monitoredSystem->update([
            'is_active' => !$monitoredSystem->is_active,
        ]);

        return response()->json([
            'success' => true,
            'data' => $monitoredSystem,
            'message' => 'Monitored system status toggled successfully'
        ]);
    });
    
    // API Token management
    Route::post('/tokens', function (Request $request) {
        $request->validate([
            'name' => 'required|string|max:255',
        ]);

        $token = $request->user()->createToken($request->name);

        return response()->json([
            'success' => true,
            'data' => [
                'token' => $token->plainTextToken,
                'name' => $request->name,
            ],
            'message' => 'API token created successfully'
        ]);
    });

    Route::get('/tokens', function (Request $request) {
        $tokens = $request->user()->tokens;

        return response()->json([
            'success' => true,
            'data' => $tokens,
            'message' => 'API tokens retrieved successfully'
        ]);
    });

    Route::delete('/tokens/{token}', function (Request $request, $tokenId) {
        $request->user()->tokens()->where('id', $tokenId)->delete();

        return response()->json([
            'success' => true,
            'message' => 'API token deleted successfully'
        ]);
    });

    // User search API
    Route::get('/users/search', [App\Http\Controllers\UserManagementController::class, 'search'])->name('api.users.search');
});