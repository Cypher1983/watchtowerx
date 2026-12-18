<?php

use App\Http\Controllers\Api\MaintenanceWindowController;
use App\Http\Controllers\Api\SystemStatusController;
use App\Services\Auth\ApiTokenService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;

// Public API routes (no authentication required)
Route::get('/health', function () {
    return response()->json(['status' => 'ok', 'timestamp' => now()]);
});

// For an outside uptime monitor: 200 while the scheduler and the queue beat,
// 503 when either is stale. Only states, no counts.
Route::get('/health/self', function (App\Services\SystemServices\SelfHealthService $health) {
    $report = $health->report();
    $state = fn (bool $ok): string => $ok ? 'ok' : 'stale';

    return response()->json([
        'status' => $state($report['ok']),
        'scheduler' => $state($report['scheduler']['ok']),
        'queue' => $state($report['queue']['ok']),
    ], $report['ok'] ? 200 : 503);
})->middleware('throttle:60,1')->name('health.self');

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

    // API Token management
    Route::post('/tokens', function (Request $request) {
        $request->validate([
            'name' => 'required|string|max:255',
            // Omitted: a full-access token, as before. Listed: only these abilities.
            'abilities' => 'sometimes|array|min:1',
            'abilities.*' => ['string', Rule::in(array_keys(ApiTokenService::ABILITIES))],
        ]);

        $token = app(ApiTokenService::class)->create($request->user(), $request->name, $request->input('abilities', []));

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
        app(ApiTokenService::class)->revoke($request->user(), (int) $tokenId);

        return response()->json([
            'success' => true,
            'message' => 'API token deleted successfully'
        ]);
    });

    // Resolv reads the up/down state of the systems linked to its applications.
    Route::get('/v1/systems/status', [SystemStatusController::class, 'index'])->name('api.v1.systems.status');

    // Deploy pipelines mute a system's alerts while they deploy.
    Route::post('/v1/systems/{system}/maintenance', [MaintenanceWindowController::class, 'store'])->name('api.v1.systems.maintenance.store');
    Route::delete('/v1/systems/{system}/maintenance', [MaintenanceWindowController::class, 'destroy'])->name('api.v1.systems.maintenance.destroy');

    // User search API
    Route::get('/users/search', [App\Http\Controllers\UserManagementController::class, 'search'])->name('api.users.search');
});
