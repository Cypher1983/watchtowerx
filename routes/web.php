<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\DashboardsController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ScheduledTasksController;
use App\Http\Controllers\MonitoredSitesController;

Route::get('/', function () {
    return auth()->check() ? redirect('/dashboard') : redirect('/login');
});

// "Email ISP" link in Telegram down alerts: signed and expiring, no login, as it is opened from a phone.
Route::get('/isp-outage-email/{site}', App\Http\Controllers\IspOutageEmailController::class)
    ->middleware(['signed', 'throttle:30,1'])
    ->name(App\Services\MonitoredSystemServices\IspOutageEmailService::ROUTE);

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/dashboard', [DashboardsController::class, 'index'])->name('dashboard');
    Route::get('/monitored-sites/dashboard/{system_id}', [MonitoredSitesController::class, 'dashboard'])->name('monitored-sites.dashboard');

    Route::get('/recent-alerts', [DashboardsController::class, 'recentalerts'])->name('recent-alerts');
    Route::get('/telegram-activity', [DashboardsController::class, 'telegramactivity'])->name('telegram-activity');
    Route::get('/telegram-activity/{telegramActivity}', [DashboardsController::class, 'showtelegramactivity'])->name('telegram-activity.show');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // Alert Contacts — global (Settings) and site-level
    Route::get('/settings/contacts', [App\Http\Controllers\AlertContactsController::class, 'index'])->name('settings.contacts.index');
    Route::post('/settings/contacts', [App\Http\Controllers\AlertContactsController::class, 'store'])->name('settings.contacts.store');
    Route::patch('/settings/contacts/{alertContact}', [App\Http\Controllers\AlertContactsController::class, 'update'])->name('settings.contacts.update');
    Route::patch('/settings/contacts/{alertContact}/toggle-active', [App\Http\Controllers\AlertContactsController::class, 'toggleActive'])->name('settings.contacts.toggle-active');
    Route::delete('/settings/contacts/{alertContact}', [App\Http\Controllers\AlertContactsController::class, 'destroy'])->name('settings.contacts.destroy');

    Route::post('/monitored-sites/{monitoredSite}/contacts', [App\Http\Controllers\AlertContactsController::class, 'siteStore'])->name('monitored-sites.contacts.store');
    Route::patch('/monitored-sites/{monitoredSite}/contacts/{alertContact}/toggle-active', [App\Http\Controllers\AlertContactsController::class, 'siteToggleActive'])->name('monitored-sites.contacts.toggle-active');
    Route::delete('/monitored-sites/{monitoredSite}/contacts/{alertContact}', [App\Http\Controllers\AlertContactsController::class, 'siteDestroy'])->name('monitored-sites.contacts.destroy');

    // Ops Board: Resolv tickets beside the systems they concern.
    Route::get('/ops-board', [App\Http\Controllers\OpsBoardController::class, 'index'])->name('ops-board.index');
    Route::get('/ops-board/tickets/{reference}', [App\Http\Controllers\OpsBoardController::class, 'ticket'])
        ->where('reference', '[A-Za-z0-9-]{1,40}')
        ->name('ops-board.ticket');

    // Repos: the GitHub organisation's repositories, builds, deploys and pull requests.
    Route::get('/repos', [App\Http\Controllers\ReposController::class, 'index'])->name('repos.index');
    Route::get('/repos/{repository}', [App\Http\Controllers\ReposController::class, 'show'])->whereNumber('repository')->name('repos.show');

    // Settings routes
    Route::get('/settings', [App\Http\Controllers\SettingsController::class, 'index'])->name('settings.index');
    Route::get('/settings/email-test', [App\Http\Controllers\EmailTestController::class, 'index'])->name('settings.email-test.index');
    Route::post('/settings/email-test/send', [App\Http\Controllers\EmailTestController::class, 'send'])->name('settings.email-test.send');
    Route::post('/settings/email-test/telegram', [App\Http\Controllers\EmailTestController::class, 'sendTelegram'])->name('settings.email-test.telegram');
    Route::patch('/settings/toggle-email', [App\Http\Controllers\SettingsController::class, 'toggleEmail'])->name('settings.toggle-email');
    Route::patch('/settings/toggle-notifications', [App\Http\Controllers\SettingsController::class, 'toggleNotifications'])->name('settings.toggle-notifications');
    Route::patch('/settings/url-monitor-timeout', [App\Http\Controllers\SettingsController::class, 'updateUrlMonitorTimeout'])->name('settings.update-url-monitor-timeout');
    Route::patch('/settings/resource-alert-thresholds', [App\Http\Controllers\SettingsController::class, 'updateResourceAlertThresholds'])->name('settings.update-resource-alert-thresholds');
    Route::patch('/settings/monitoring', [App\Http\Controllers\SettingsController::class, 'updateMonitoringDefaults'])->name('settings.update-monitoring');
    Route::patch('/settings/beacon-silence-threshold', [App\Http\Controllers\SettingsController::class, 'updateBeaconSilenceThreshold'])->name('settings.update-beacon-silence-threshold');
    Route::patch('/settings/monitoring-telegram-channel', [App\Http\Controllers\SettingsController::class, 'updateMonitoringTelegramChannel'])->name('settings.update-monitoring-telegram-channel');
    Route::patch('/settings/environment-alerts/{environment}', [App\Http\Controllers\SettingsController::class, 'updateEnvironmentAlertPolicy'])->name('settings.update-environment-alert-policy');
    Route::patch('/settings/ops-board-idle-clock', [App\Http\Controllers\SettingsController::class, 'updateOpsBoardIdleClock'])->name('settings.update-ops-board-idle-clock');
    Route::patch('/settings/resolv', [App\Http\Controllers\SettingsController::class, 'updateResolvConnection'])->name('settings.update-resolv');
    Route::patch('/settings/github', [App\Http\Controllers\SettingsController::class, 'updateGitHubConnection'])->name('settings.update-github');
    Route::post('/settings/github/test', [App\Http\Controllers\SettingsController::class, 'testGitHubConnection'])->name('settings.test-github');
    Route::patch('/settings/theme', [App\Http\Controllers\SettingsController::class, 'updateTheme'])->name('settings.update-theme');
    // Generic route for future settings
    Route::patch('/settings/toggle/{field}', [App\Http\Controllers\SettingsController::class, 'toggleGeneric'])->name('settings.toggle-generic');

    // Old Telegram page URLs: they redirect to the Settings Telegram tab, which
    // saves through the /api/settings/telegram-configs routes below.
    Route::get('/settings/telegram', [App\Http\Controllers\TelegramSettingsController::class, 'configsIndex'])->name('settings.telegram');
    Route::get('/settings/telegram-configs', [App\Http\Controllers\TelegramSettingsController::class, 'configsIndex'])->name('settings.telegram-configs.index');
    Route::get('/settings/telegram-configs/create', [App\Http\Controllers\TelegramSettingsController::class, 'configsCreate'])->name('settings.telegram-configs.create');
    Route::get('/settings/telegram-configs/{telegramConfig}', [App\Http\Controllers\TelegramSettingsController::class, 'configsShow'])->name('settings.telegram-configs.show');
    Route::get('/settings/telegram-configs/{telegramConfig}/edit', [App\Http\Controllers\TelegramSettingsController::class, 'configsEdit'])->name('settings.telegram-configs.edit');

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
    Route::patch('/monitored-sites/{monitoredSite}/toggle-http-checks', [App\Http\Controllers\MonitoredSitesController::class, 'toggleHttpChecks'])->name('monitored-sites.toggle-http-checks');
    Route::patch('/monitored-sites/{monitoredSite}/toggle-beaconx-monitoring', [App\Http\Controllers\MonitoredSitesController::class, 'toggleBeaconXMonitoring'])->name('monitored-sites.toggle-beaconx-monitoring');
    Route::post('/monitored-sites/{monitoredSite}/check', [App\Http\Controllers\MonitoredSitesController::class, 'runCheck'])->middleware('throttle:site-check')->name('monitored-sites.check');
    Route::post('/monitored-sites/{monitoredSite}/acknowledge', [App\Http\Controllers\MonitoredSitesController::class, 'acknowledgeOutage'])->name('monitored-sites.acknowledge');
    Route::post('/monitored-sites/{monitoredSite}/regenerate-api-token', [App\Http\Controllers\MonitoredSitesController::class, 'regenerateApiToken'])->name('monitored-sites.regenerate-api-token');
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

    // Servers the monitored systems are hosted on
    Route::patch('/servers/{serverId}/restore', [App\Http\Controllers\ServerController::class, 'restore'])->name('servers.restore');
    Route::patch('/servers/{server}/systems/{monitoredSystem}', [App\Http\Controllers\ServerController::class, 'assignSystem'])->name('servers.assign-system');
    Route::patch('/servers/{server}/reported-specs', [App\Http\Controllers\ServerController::class, 'applyReportedSpecs'])->name('servers.apply-reported-specs');
    Route::resource('servers', App\Http\Controllers\ServerController::class);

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

    // Error records are written by the monitors; the UI only lists them.
    Route::resource('errors', App\Http\Controllers\ErrorsController::class)->only('index');

});

// ─── Test Email Routes (local dev only) ──────────────────────────────────────
if (app()->environment('local')) {
    Route::prefix('email-test')->name('email-test.')->group(function () {

        Route::get('/', function () {
            $token   = csrf_token();
            // Everything echoed into this hand-built page is escaped: the flash message
            // repeats the submitted address, and RFC email syntax allows <, > and quotes.
            $mailer  = e(config('mail.default'));
            $host    = e(config("mail.mailers." . config('mail.default') . ".host", 'n/a'));

            $resourceScenarios = [
                'cpu-critical'  => 'CPU Critical (91%)',
                'ram-warning'   => 'RAM Warning (77%)',
                'disk-low'      => 'Disk Low (52%)',
                'cpu-ram'       => 'CPU + RAM',
                'all-metrics'   => 'All Three Metrics',
                'all-critical'  => 'All Critical (90%+)',
                'multi-server'  => '3 Servers (mixed alerts)',
            ];

            $simpleEmails = [
                ['key' => 'site-down', 'name' => 'Site Down Alert'],
                ['key' => 'site-up',   'name' => 'Site Up / Recovery Alert'],
                ['key' => 'welcome',   'name' => 'Welcome Email'],
            ];

            $simpleRows = implode('', array_map(fn($e) => "
                <tr>
                    <td style='padding:10px 16px'>{$e['name']}</td>
                    <td style='padding:10px 16px'>
                        <form method='POST' action='/email-test/{$e['key']}'>
                            <input type='hidden' name='_token' value='{$token}'>
                            <input type='email' name='to' placeholder='you@example.com' required
                                style='padding:6px 10px;border:1px solid #ccc;border-radius:4px;width:220px'>
                            <button type='submit'
                                style='padding:6px 14px;background:#4f46e5;color:#fff;border:none;border-radius:4px;cursor:pointer;margin-left:6px'>
                                Send
                            </button>
                        </form>
                    </td>
                </tr>", $simpleEmails));

            $resourceRows = implode('', array_map(fn($label, $key) => "
                <tr>
                    <td style='padding:10px 16px;color:#555'>{$label}</td>
                    <td style='padding:10px 16px'>
                        <form method='POST' action='/email-test/resource-threshold'>
                            <input type='hidden' name='_token' value='{$token}'>
                            <input type='hidden' name='scenario' value='{$key}'>
                            <input type='email' name='to' placeholder='you@example.com' required
                                style='padding:6px 10px;border:1px solid #ccc;border-radius:4px;width:200px'>
                            <button type='submit'
                                style='padding:6px 14px;background:#d97706;color:#fff;border:none;border-radius:4px;cursor:pointer;margin-left:6px'>
                                Send
                            </button>
                        </form>
                    </td>
                </tr>", $resourceScenarios, array_keys($resourceScenarios)));

            $flash = session('success') ? "<div style='background:#d1fae5;border:1px solid #6ee7b7;padding:12px 16px;border-radius:6px;margin-bottom:20px;color:#065f46'>" . e(session('success')) . "</div>" : '';

            return response("<!DOCTYPE html><html><head><meta charset='utf-8'>
                <title>WatchTowerX — Test Emails</title>
                <style>
                    body{font-family:sans-serif;padding:40px;color:#333;max-width:760px}
                    table{border-collapse:collapse;width:100%;margin-bottom:32px}
                    tr{border-bottom:1px solid #e5e7eb}
                    th{text-align:left;padding:10px 16px;background:#f9fafb;color:#6b7280;font-size:12px;text-transform:uppercase}
                    h3{margin:24px 0 8px;color:#374151}
                </style></head><body>
                <h2>WatchTowerX — Send Test Emails</h2>
                <p style='color:#6b7280'>Mailer: <strong>{$mailer}</strong> → <strong>{$host}</strong></p>
                {$flash}
                <h3>Standard Emails</h3>
                <table><thead><tr><th>Email</th><th>Send to</th></tr></thead><tbody>{$simpleRows}</tbody></table>
                <h3>Resource Threshold Alert — Scenarios</h3>
                <table><thead><tr><th>Scenario</th><th>Send to</th></tr></thead><tbody>{$resourceRows}</tbody></table>
                </body></html>")->header('Content-Type', 'text/html');
        })->name('index');

        Route::post('/site-down', function (\Illuminate\Http\Request $r) {
            $r->validate(['to' => 'required|email']);
            $site = new \App\Models\MonitoredSystem([
                'name'                 => 'Production API',
                'url'                  => 'https://api.example.com',
                'status'               => 'down',
                'consecutive_failures' => 5,
                'last_checked_at'      => now()->subMinutes(3),
                'last_downtime_at'     => now()->subMinutes(12),
                'is_online'            => false,
            ]);
            \Illuminate\Support\Facades\Mail::to($r->to)->send(new \App\Mail\SiteDownAlert($site));
            return back()->with('success', "Site Down Alert sent to {$r->to}");
        })->name('site-down');

        Route::post('/site-up', function (\Illuminate\Http\Request $r) {
            $r->validate(['to' => 'required|email']);
            $site = new \App\Models\MonitoredSystem([
                'name'             => 'Production API',
                'url'              => 'https://api.example.com',
                'status'           => 'up',
                'last_checked_at'  => now(),
                'last_downtime_at' => now()->subMinutes(47),
                'is_online'        => true,
                'response_times'   => [210, 195, 230, 205, 188],
            ]);
            \Illuminate\Support\Facades\Mail::to($r->to)->send(new \App\Mail\SiteUpAlert($site));
            return back()->with('success', "Site Up Alert sent to {$r->to}");
        })->name('site-up');

        Route::post('/welcome', function (\Illuminate\Http\Request $r) {
            $r->validate(['to' => 'required|email']);
            $user = new \App\Models\User(['name' => 'Jane Doe', 'email' => $r->to]);
            $user->created_at = now();
            \Illuminate\Support\Facades\Mail::to($r->to)->send(new \App\Mail\WelcomeEmail($user, 'Temp@Pass123!'));
            return back()->with('success', "Welcome Email sent to {$r->to}");
        })->name('welcome');

        Route::post('/resource-threshold', function (\Illuminate\Http\Request $r) {
            $r->validate(['to' => 'required|email', 'scenario' => 'required|string']);

            $server1 = new \App\Models\MonitoredSystem(['name' => 'Web Server 01', 'url' => 'https://server01.example.com']);
            $server2 = new \App\Models\MonitoredSystem(['name' => 'Database Server', 'url' => 'https://db.example.com']);
            $server3 = new \App\Models\MonitoredSystem(['name' => 'Cache Server',    'url' => 'https://cache.example.com']);

            $scenarios = [
                'cpu-critical' => [
                    ['server' => $server1, 'crossings' => [
                        ['label' => 'CPU Usage', 'value' => 91.4, 'threshold' => 90],
                    ]],
                ],
                'ram-warning' => [
                    ['server' => $server1, 'crossings' => [
                        ['label' => 'RAM Usage', 'value' => 77.2, 'threshold' => 75],
                    ]],
                ],
                'disk-low' => [
                    ['server' => $server1, 'crossings' => [
                        ['label' => 'Disk Usage', 'value' => 52.8, 'threshold' => 50],
                    ]],
                ],
                'cpu-ram' => [
                    ['server' => $server1, 'crossings' => [
                        ['label' => 'CPU Usage', 'value' => 88.1, 'threshold' => 75],
                        ['label' => 'RAM Usage', 'value' => 76.5, 'threshold' => 75],
                    ]],
                ],
                'all-metrics' => [
                    ['server' => $server1, 'crossings' => [
                        ['label' => 'CPU Usage',  'value' => 91.4, 'threshold' => 90],
                        ['label' => 'RAM Usage',  'value' => 77.2, 'threshold' => 75],
                        ['label' => 'Disk Usage', 'value' => 52.8, 'threshold' => 50],
                    ]],
                ],
                'all-critical' => [
                    ['server' => $server1, 'crossings' => [
                        ['label' => 'CPU Usage',  'value' => 94.7, 'threshold' => 90],
                        ['label' => 'RAM Usage',  'value' => 92.3, 'threshold' => 90],
                        ['label' => 'Disk Usage', 'value' => 91.1, 'threshold' => 90],
                    ]],
                ],
                'multi-server' => [
                    ['server' => $server1, 'crossings' => [
                        ['label' => 'CPU Usage', 'value' => 91.4, 'threshold' => 90],
                        ['label' => 'RAM Usage', 'value' => 77.2, 'threshold' => 75],
                    ]],
                    ['server' => $server2, 'crossings' => [
                        ['label' => 'Disk Usage', 'value' => 88.6, 'threshold' => 75],
                    ]],
                    ['server' => $server3, 'crossings' => [
                        ['label' => 'RAM Usage',  'value' => 92.1, 'threshold' => 90],
                        ['label' => 'CPU Usage',  'value' => 51.3, 'threshold' => 50],
                    ]],
                ],
            ];

            $servers = $scenarios[$r->scenario] ?? $scenarios['all-metrics'];
            \Illuminate\Support\Facades\Mail::to($r->to)->send(new \App\Mail\ResourceThresholdAlert($servers));
            return back()->with('success', "Resource Threshold Alert ({$r->scenario}) sent to {$r->to}");
        })->name('resource-threshold');

    });
}

// ─────────────────────────────────────────────────────────────────────────────
// Alert sounds
// An alert sound's file: for the Settings preview and the Ops Board TV, so outside /settings.
Route::middleware(['auth', 'verified'])->get('/alert-sounds/{alertSound}/file', [\App\Http\Controllers\Settings\AlertSoundsController::class, 'file'])
    ->name('alert-sounds.file');

// Settings > Alert sounds: the Ops Board TV's sound library.
Route::middleware(['auth', 'verified'])->prefix('settings/alert-sounds')->name('settings.alert-sounds.')->group(function () {
    Route::get('/', [\App\Http\Controllers\Settings\AlertSoundsController::class, 'index'])->name('index');
    Route::post('/', [\App\Http\Controllers\Settings\AlertSoundsController::class, 'store'])->name('store');
    Route::put('/events', [\App\Http\Controllers\Settings\AlertSoundsController::class, 'updateEvents'])->name('events.update');
    Route::patch('/switch', [\App\Http\Controllers\Settings\AlertSoundsController::class, 'toggleSounds'])->name('switch');
    Route::put('/{alertSound}', [\App\Http\Controllers\Settings\AlertSoundsController::class, 'update'])->name('update')->whereNumber('alertSound');
    Route::delete('/{alertSound}', [\App\Http\Controllers\Settings\AlertSoundsController::class, 'destroy'])->name('destroy');
    Route::patch('/{alertSound}/restore', [\App\Http\Controllers\Settings\AlertSoundsController::class, 'restore'])->name('restore')->withTrashed();
});

// ─────────────────────────────────────────────────────────────────────────────
// Email Mailboxes
Route::middleware(['auth', 'verified'])->prefix('settings/email-mailboxes')->name('settings.email-mailboxes.')->group(function () {
    Route::get('/', [\App\Http\Controllers\Settings\EmailMailboxesController::class, 'index'])->name('index');
    Route::get('/create', [\App\Http\Controllers\Settings\EmailMailboxesController::class, 'create'])->name('create');
    Route::post('/', [\App\Http\Controllers\Settings\EmailMailboxesController::class, 'store'])->name('store');
    Route::get('/{emailMailbox}', [\App\Http\Controllers\Settings\EmailMailboxesController::class, 'show'])->name('show');
    Route::get('/{emailMailbox}/edit', [\App\Http\Controllers\Settings\EmailMailboxesController::class, 'edit'])->name('edit');
    Route::put('/{emailMailbox}', [\App\Http\Controllers\Settings\EmailMailboxesController::class, 'update'])->name('update');
    Route::delete('/{emailMailbox}', [\App\Http\Controllers\Settings\EmailMailboxesController::class, 'destroy'])->name('destroy');
    Route::patch('/{id}/restore', [\App\Http\Controllers\Settings\EmailMailboxesController::class, 'restore'])->name('restore');
    Route::delete('/{id}/force', [\App\Http\Controllers\Settings\EmailMailboxesController::class, 'forceDelete'])->name('force-delete');
    Route::patch('/{emailMailbox}/toggle-active', [\App\Http\Controllers\Settings\EmailMailboxesController::class, 'toggleActive'])->name('toggle-active');
    Route::post('/{emailMailbox}/test-connection', [\App\Http\Controllers\Settings\EmailMailboxesController::class, 'testConnection'])->name('test-connection');
    // Routing rules nested under mailbox
    Route::post('/{emailMailbox}/rules', [\App\Http\Controllers\Settings\EmailRoutingRulesController::class, 'store'])->name('rules.store');
    Route::put('/{emailMailbox}/rules/{rule}', [\App\Http\Controllers\Settings\EmailRoutingRulesController::class, 'update'])->name('rules.update');
    Route::delete('/{emailMailbox}/rules/{rule}', [\App\Http\Controllers\Settings\EmailRoutingRulesController::class, 'destroy'])->name('rules.destroy');
    Route::patch('/{emailMailbox}/rules/reorder', [\App\Http\Controllers\Settings\EmailRoutingRulesController::class, 'reorder'])->name('rules.reorder');
});

require __DIR__ . '/auth.php';
