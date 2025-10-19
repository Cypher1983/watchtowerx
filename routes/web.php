<?php

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\DashboardsController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ScheduledTasksController;
use Carbon\Carbon;

Route::get('/', function () {
    return redirect()->route('dashboard');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/dashboard', [DashboardsController::class, 'index'])->name('dashboard');
    Route::get('/recent-alerts', [DashboardsController::class, 'recentalerts'])->name('recent-alerts');
    Route::get('/telegram-activity', [DashboardsController::class, 'telegramactivity'])->name('telegram-activity');
    
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    
    // Monitored Sites routes
    Route::resource('monitored-sites', App\Http\Controllers\MonitoredSitesController::class)->parameters([
        'monitored-sites' => 'monitoredSite'
    ]);
    Route::patch('/monitored-sites/{monitoredSite}/toggle-active', [App\Http\Controllers\MonitoredSitesController::class, 'toggleActive'])->name('monitored-sites.toggle-active');
    
    // Scheduled Tasks routes
    Route::resource('scheduled-tasks', ScheduledTasksController::class)->parameters([
        'scheduled-tasks' => 'scheduledTask'
    ]);
    Route::patch('/scheduled-tasks/{scheduledTask}/toggle-enabled', [ScheduledTasksController::class, 'toggleEnabled'])->name('scheduled-tasks.toggle-enabled');
    
    // User Management routes (admin only)
    Route::get('/users', [App\Http\Controllers\UserManagementController::class, 'index'])->name('users.index');
    Route::patch('/users/{user}/roles', [App\Http\Controllers\UserManagementController::class, 'updateRoles'])->name('users.update-roles');
    
    Route::get('/telegram-test', function () {
        $response = Http::post(
            "https://api.telegram.org/bot" . config('app.telegram_bot_token') . "/sendMessage",
            [
                'chat_id' => config('app.telegram_chat_id'),
                'text' => 'Test message',
            ]
        );

        return $response->body();
    });
    
    // Update uptime cache route (for testing/manual trigger)
    Route::get('/update-uptime-cache', function () {
        $service = new App\Services\UptimeCalculationService();
        $service->updateAllUptimeCache();
        
        return response()->json([
            'message' => 'Uptime cache updated successfully',
            'stats' => $service->getUptimeStatistics()
        ]);
    })->name('update-uptime-cache');
    

});

require __DIR__.'/auth.php';
