<?php

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\DashboardsController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ScheduledTasksController;
use App\Http\Controllers\MonitoredSitesController;
use App\Services\SystemServices\ThemeService;
use Carbon\Carbon;
use Illuminate\Contracts\Queue\Monitor;
use Inertia\Inertia;

// Beacon API route (no authentication required - uses token auth)
Route::post('/v1/report', [\App\Http\Controllers\BeaconController::class, 'store'])
    ->middleware(\App\Http\Middleware\AuthenticateBeacon::class);

Route::get('/', function () {
    return auth()->check() ? redirect('/dashboard') : redirect('/login');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/dashboard', [DashboardsController::class, 'index'])->name('dashboard');
    Route::get('/monitored-sites/dashboard/{system_id}', [MonitoredSitesController::class, 'dashboard'])->name('monitored-sites.dashboard');

    // User Profile routes (extended)
    Route::get('/my-profile', [App\Http\Controllers\UserProfileController::class, 'show'])->name('my-profile.show');
    Route::get('/my-profile/edit', [App\Http\Controllers\UserProfileController::class, 'edit'])->name('my-profile.edit');
    Route::patch('/my-profile', [App\Http\Controllers\UserProfileController::class, 'update'])->name('my-profile.update');
    Route::patch('/my-profile/password', [App\Http\Controllers\UserProfileController::class, 'updatePassword'])->name('my-profile.update-password');
    Route::delete('/my-profile', [App\Http\Controllers\UserProfileController::class, 'destroy'])->name('my-profile.destroy');
    Route::get('/recent-alerts', [DashboardsController::class, 'recentalerts'])->name('recent-alerts');
    Route::get('/telegram-activity', [DashboardsController::class, 'telegramactivity'])->name('telegram-activity');
    Route::get('/telegram-activity/{telegramActivity}', [DashboardsController::class, 'showtelegramactivity'])->name('telegram-activity.show');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // Settings routes
    Route::get('/settings', [App\Http\Controllers\SettingsController::class, 'index'])->name('settings.index');
    Route::patch('/settings/toggle-email', [App\Http\Controllers\SettingsController::class, 'toggleEmail'])->name('settings.toggle-email');
    Route::patch('/settings/toggle-notifications', [App\Http\Controllers\SettingsController::class, 'toggleNotifications'])->name('settings.toggle-notifications');
    Route::patch('/settings/url-monitor-timeout', [App\Http\Controllers\SettingsController::class, 'updateUrlMonitorTimeout'])->name('settings.update-url-monitor-timeout');
    Route::patch('/settings/theme', [App\Http\Controllers\SettingsController::class, 'updateTheme'])->name('settings.update-theme');
    // Generic route for future settings
    Route::patch('/settings/toggle/{field}', [App\Http\Controllers\SettingsController::class, 'toggleGeneric'])->name('settings.toggle-generic');

    // Telegram settings routes
    Route::get('/settings/telegram', [App\Http\Controllers\TelegramSettingsController::class, 'configsIndex'])->name('settings.telegram');
    Route::get('/settings/telegram-configs', [App\Http\Controllers\TelegramSettingsController::class, 'configsIndex'])->name('settings.telegram-configs.index');
    Route::get('/settings/telegram-configs/create', [App\Http\Controllers\TelegramSettingsController::class, 'configsCreate'])->name('settings.telegram-configs.create');
    Route::post('/settings/telegram-configs', [App\Http\Controllers\TelegramSettingsController::class, 'configsStore'])->name('settings.telegram-configs.store');
    Route::get('/settings/telegram-configs/{telegramConfig}', [App\Http\Controllers\TelegramSettingsController::class, 'configsShow'])->name('settings.telegram-configs.show');
    Route::get('/settings/telegram-configs/{telegramConfig}/edit', [App\Http\Controllers\TelegramSettingsController::class, 'configsEdit'])->name('settings.telegram-configs.edit');
    Route::put('/settings/telegram-configs/{telegramConfig}', [App\Http\Controllers\TelegramSettingsController::class, 'configsUpdate'])->name('settings.telegram-configs.update');
    Route::delete('/settings/telegram-configs/{telegramConfig}', [App\Http\Controllers\TelegramSettingsController::class, 'configsDestroy'])->name('settings.telegram-configs.destroy');

    // Telegram configuration API routes
    Route::get('/api/settings/telegram-configs', [App\Http\Controllers\TelegramSettingsController::class, 'getConfigs'])->name('api.settings.telegram-configs');
    Route::post('/api/settings/telegram-configs', [App\Http\Controllers\TelegramSettingsController::class, 'createConfig'])->name('api.settings.telegram-configs.create');
    Route::patch('/api/settings/telegram-configs', [App\Http\Controllers\TelegramSettingsController::class, 'updateConfig'])->name('api.settings.telegram-configs.update');
    Route::patch('/api/settings/telegram-configs/toggle', [App\Http\Controllers\TelegramSettingsController::class, 'toggleConfig'])->name('api.settings.telegram-configs.toggle');
    Route::delete('/api/settings/telegram-configs', [App\Http\Controllers\TelegramSettingsController::class, 'deleteConfig'])->name('api.settings.telegram-configs.delete');

    // Monitored Sites routes
    Route::resource('monitored-sites', App\Http\Controllers\MonitoredSitesController::class)->parameters([
        'monitored-sites' => 'monitoredSite'
    ]);
    Route::patch('/monitored-sites/{monitoredSite}/toggle-active', [App\Http\Controllers\MonitoredSitesController::class, 'toggleActive'])->name('monitored-sites.toggle-active');
    Route::patch('/monitored-sites/{monitoredSite}/toggle-cron-monitoring', [App\Http\Controllers\MonitoredSitesController::class, 'toggleCronMonitoring'])->name('monitored-sites.toggle-cron-monitoring');
    Route::patch('/monitored-sites/{monitoredSite}/toggle-beaconx-monitoring', [App\Http\Controllers\MonitoredSitesController::class, 'toggleBeaconXMonitoring'])->name('monitored-sites.toggle-beaconx-monitoring');
    Route::post('/monitored-sites/{id}/regenerate-api-token', [App\Http\Controllers\MonitoredSitesController::class, 'regenerateApiToken'])->name('monitored-sites.regenerate-api-token');
    Route::patch('/monitored-sites/{monitoredSiteId}/restore', [App\Http\Controllers\MonitoredSitesController::class, 'restore'])->name('monitored-sites.restore');
    Route::delete('/monitored-sites/{monitoredSiteId}/force-delete', [App\Http\Controllers\MonitoredSitesController::class, 'forceDelete'])->name('monitored-sites.force-delete');
    Route::get('/monitored-sites/export/csv', [App\Http\Controllers\MonitoredSitesController::class, 'export'])->name('monitored-sites.export');

    // ISP routes
    Route::resource('isps', App\Http\Controllers\IspController::class)->parameters([
        'isps' => 'isp'
    ]);
    Route::patch('/isps/{isp}/toggle-active', [App\Http\Controllers\IspController::class, 'toggleActive'])->name('isps.toggle-active');
    Route::patch('/isps/{ispId}/restore', [App\Http\Controllers\IspController::class, 'restore'])->name('isps.restore');
    Route::delete('/isps/{ispId}/force-delete', [App\Http\Controllers\IspController::class, 'forceDelete'])->name('isps.force-delete');
    Route::get('/isps/export/csv', [App\Http\Controllers\IspController::class, 'export'])->name('isps.export');

    // Scheduled Tasks routes
    Route::resource('scheduled-tasks', ScheduledTasksController::class)->parameters([
        'scheduled-tasks' => 'scheduledTask'
    ]);
    Route::patch('/scheduled-tasks/{scheduledTask}/toggle-enabled', [ScheduledTasksController::class, 'toggleEnabled'])->name('scheduled-tasks.toggle-enabled');
    Route::post('/scheduled-tasks/{scheduledTask}/execute', [ScheduledTasksController::class, 'execute'])->name('scheduled-tasks.execute');
    Route::patch('/scheduled-tasks/{scheduledTask}/restore', [ScheduledTasksController::class, 'restore'])->name('scheduled-tasks.restore');
    Route::delete('/scheduled-tasks/{scheduledTask}/force-delete', [ScheduledTasksController::class, 'forceDelete'])->name('scheduled-tasks.force-delete');

    // Role Management routes (admin only)
    Route::get('/roles/export/csv', [App\Http\Controllers\RoleController::class, 'export'])->name('roles.export');
    Route::post('/roles/bulk-action', [App\Http\Controllers\RoleController::class, 'bulkAction'])->name('roles.bulk-action');
    Route::patch('/roles/{role}/permissions', [App\Http\Controllers\RoleController::class, 'updatePermissions'])->name('roles.update-permissions');
    Route::patch('/roles/{role}/restore', [App\Http\Controllers\RoleController::class, 'restore'])->name('roles.restore');
    Route::delete('/roles/{role}/force-delete', [App\Http\Controllers\RoleController::class, 'forceDelete'])->name('roles.force-delete');
    Route::get('/roles/statistics', [App\Http\Controllers\RoleController::class, 'statistics'])->name('roles.statistics');
    Route::get('/roles/search', [App\Http\Controllers\RoleController::class, 'search'])->name('roles.search');
    Route::resource('roles', App\Http\Controllers\RoleController::class);

    // User Management routes (admin only)
    Route::get('/users/export/csv', [App\Http\Controllers\UserManagementController::class, 'export'])->name('users.export');
    Route::post('/users/bulk-action', [App\Http\Controllers\UserManagementController::class, 'bulkAction'])->name('users.bulk-action');
    Route::patch('/users/{user}/roles', [App\Http\Controllers\UserManagementController::class, 'updateRoles'])->name('users.update-roles');
    Route::patch('/users/{user}/toggle-status', [App\Http\Controllers\UserManagementController::class, 'toggleStatus'])->name('users.toggle-status');
    Route::resource('users', App\Http\Controllers\UserManagementController::class);

    Route::resource('errors', App\Http\Controllers\ErrorsController::class);

    // routes/api.php

    Route::get('/telegram-test', function () {
        $botToken = \App\Services\SystemServices\TelegramConfigService::getToken('support');
        $chatId = \App\Services\SystemServices\TelegramConfigService::getChatId('support');

        if (!$botToken || !$chatId) {
            return response()->json(['error' => 'Telegram support configuration not found'], 404);
        }

        $response = Http::post(
            "https://api.telegram.org/bot{$botToken}/sendMessage",
            [
                'chat_id' => $chatId,
                'text' => 'Test message from WatchTowerX',
            ]
        );

        return $response->body();
    });

    // Update uptime cache route (for testing/manual trigger)
    Route::get('/update-uptime-cache', function () {
        $service = new App\Services\MonitoredSystemServices\UptimeCalculationService();
        $service->updateAllUptimeCache();

        return response()->json([
            'message' => 'Uptime cache updated successfully',
            'stats' => $service->getUptimeStatistics()
        ]);
    })->name('update-uptime-cache');

    // Theme debugging route
    Route::get('/test-theme', function () {
        $user = auth()->user();

        return response()->json([
            'user_logged_in' => auth()->check(),
            'user_id' => $user?->id,
            'user_theme_preference' => $user?->theme_preference,
            'current_theme' => $user ? ThemeService::getUserTheme($user) : ThemeService::getDefaultTheme(),
            'allowed_themes' => ThemeService::getAllowedThemes(),
            'theme_options' => ThemeService::getThemeOptions(),
            'html_class_should_be' => 'theme-' . ($user?->theme_preference ?? 'dark'),
        ], 200, [], JSON_PRETTY_PRINT);
    })->name('test-theme');
});

require __DIR__ . '/auth.php';
