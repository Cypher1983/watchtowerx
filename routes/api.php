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
    Route::patch('/monitored-systems/{monitoredSystem}/toggle-active', function (\App\Models\MonitoredSystem $monitoredSystem, Request $request) {
        $request->user()->authorize('toggleActive', $monitoredSystem);
        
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