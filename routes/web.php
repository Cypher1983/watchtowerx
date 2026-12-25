<?php

use App\Http\Controllers\AlertContactsController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\CronJobSettingsController;
use App\Http\Controllers\DashboardsController;
use App\Http\Controllers\EmailTestController;
use App\Http\Controllers\ErrorsController;
use App\Http\Controllers\HelpController;
use App\Http\Controllers\IspController;
use App\Http\Controllers\IspNotificationReferenceController;
use App\Http\Controllers\IspOutageEmailController;
use App\Http\Controllers\MaintenanceSchedulesController;
use App\Http\Controllers\MonitoredSitesController;
use App\Http\Controllers\NotifyIspController;
use App\Http\Controllers\OpenResolvOutageTicketController;
use App\Http\Controllers\OpsBoardController;
use App\Http\Controllers\ProfileApiTokenController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProfileDailyDigestController;
use App\Http\Controllers\ProfileOnCallController;
use App\Http\Controllers\ProfileTelegramController;
use App\Http\Controllers\ReposController;
use App\Http\Controllers\ResendTelegramActivityController;
use App\Http\Controllers\RetryResolvOutageTicketController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\ScheduledTasksController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SecurityController;
use App\Http\Controllers\ServerController;
use App\Http\Controllers\Settings\AlertSoundsController;
use App\Http\Controllers\Settings\EmailMailboxesController;
use App\Http\Controllers\Settings\EmailRoutingRulesController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\TelegramSettingsController;
use App\Http\Controllers\UserManagementController;
use App\Mail\ResourceThresholdAlert;
use App\Mail\SiteDownAlert;
use App\Mail\SiteUpAlert;
use App\Mail\WelcomeEmail;
use App\Models\MonitoredSystem;
use App\Models\User;
use App\Services\MonitoredSystemServices\IspOutageEmailService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return auth()->check() ? redirect('/dashboard') : redirect('/login');
});

// "Email ISP" link in Telegram down alerts: signed and expiring, no login, as it is opened from a phone.
Route::get('/isp-outage-email/{site}', IspOutageEmailController::class)
    ->middleware(['signed', 'throttle:30,1'])
    ->name(IspOutageEmailService::ROUTE);
Route::post('/isp-outage-email/{site}/send', [IspOutageEmailController::class, 'send'])
    ->middleware(['signed', 'throttle:10,1'])
    ->name(IspOutageEmailService::SEND_ROUTE);
// The same for one email listing several sites of an ISP, from a server's combined alert.
Route::get('/isp-outage-email/isp/{isp}', [IspOutageEmailController::class, 'group'])
    ->middleware(['signed', 'throttle:30,1'])
    ->name(IspOutageEmailService::GROUP_ROUTE);
Route::post('/isp-outage-email/isp/{isp}/send', [IspOutageEmailController::class, 'sendGroup'])
    ->middleware(['signed', 'throttle:10,1'])
    ->name(IspOutageEmailService::GROUP_SEND_ROUTE);

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/dashboard', [DashboardsController::class, 'index'])->name('dashboard');
    Route::get('/monitored-sites/dashboard/{system_id}', [MonitoredSitesController::class, 'dashboard'])->name('monitored-sites.dashboard');

    Route::get('/recent-alerts', [DashboardsController::class, 'recentalerts'])->name('recent-alerts');
    Route::get('/telegram-activity', [DashboardsController::class, 'telegramactivity'])->name('telegram-activity');
    Route::get('/telegram-activity/{telegramActivity}', [DashboardsController::class, 'showtelegramactivity'])->name('telegram-activity.show');
    Route::post('/telegram-activity/{telegramActivity}/resend', ResendTelegramActivityController::class)->middleware('throttle:10,1')->name('telegram-activity.resend');
    Route::post('/resolv-outage-tickets/{resolvOutageTicket}/retry', RetryResolvOutageTicketController::class)->middleware('throttle:10,1')->name('resolv-outage-tickets.retry');
    Route::post('/monitored-sites/{monitoredSite}/resolv-ticket', OpenResolvOutageTicketController::class)->middleware('throttle:10,1')->name('monitored-sites.resolv-ticket.open');
    Route::post('/monitored-sites/{monitoredSite}/isp-email', NotifyIspController::class)->middleware('throttle:10,1')->name('monitored-sites.isp-email.send');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    Route::post('/profile/telegram', [ProfileTelegramController::class, 'store'])->middleware('throttle:10,1')->name('profile.telegram.store');
    Route::delete('/profile/telegram', [ProfileTelegramController::class, 'destroy'])->name('profile.telegram.destroy');
    Route::patch('/profile/on-call', [ProfileOnCallController::class, 'update'])->name('profile.on-call.update');
    Route::patch('/profile/daily-digest', [ProfileDailyDigestController::class, 'update'])->name('profile.daily-digest.update');
    Route::post('/profile/api-tokens', [ProfileApiTokenController::class, 'store'])->middleware('throttle:10,1')->name('profile.api-tokens.store');
    Route::delete('/profile/api-tokens/{token}', [ProfileApiTokenController::class, 'destroy'])->whereNumber('token')->name('profile.api-tokens.destroy');

    // Alert Contacts — global (Settings) and site-level
    Route::get('/settings/contacts', [AlertContactsController::class, 'index'])->name('settings.contacts.index');
    Route::post('/settings/contacts', [AlertContactsController::class, 'store'])->name('settings.contacts.store');
    Route::patch('/settings/contacts/{alertContact}', [AlertContactsController::class, 'update'])->name('settings.contacts.update');
    Route::patch('/settings/contacts/{alertContact}/toggle-active', [AlertContactsController::class, 'toggleActive'])->name('settings.contacts.toggle-active');
    Route::delete('/settings/contacts/{alertContact}', [AlertContactsController::class, 'destroy'])->name('settings.contacts.destroy');

    Route::post('/monitored-sites/{monitoredSite}/contacts', [AlertContactsController::class, 'siteStore'])->name('monitored-sites.contacts.store');
    Route::patch('/monitored-sites/{monitoredSite}/contacts/{alertContact}/toggle-active', [AlertContactsController::class, 'siteToggleActive'])->name('monitored-sites.contacts.toggle-active');
    Route::delete('/monitored-sites/{monitoredSite}/contacts/{alertContact}', [AlertContactsController::class, 'siteDestroy'])->name('monitored-sites.contacts.destroy');

    // Ops Board: Resolv tickets beside the systems they concern.
    Route::get('/ops-board', [OpsBoardController::class, 'index'])->name('ops-board.index');
    Route::get('/ops-board/tickets/{reference}', [OpsBoardController::class, 'ticket'])
        ->where('reference', '[A-Za-z0-9-]{1,40}')
        ->name('ops-board.ticket');
    Route::patch('/ops-board/tickets/{reference}', [OpsBoardController::class, 'updateTicket'])
        ->where('reference', '[A-Za-z0-9-]{1,40}')
        ->middleware('throttle:30,1')
        ->name('ops-board.ticket.update');

    // Repos: the GitHub organisation's repositories, builds, deploys and pull requests.
    Route::get('/repos', [ReposController::class, 'index'])->name('repos.index');
    Route::get('/repos/{repository}', [ReposController::class, 'show'])->whereNumber('repository')->name('repos.show');

    // Fleet-wide security findings.
    Route::get('/security', [SecurityController::class, 'index'])->name('security.index');
    Route::get('/help', [HelpController::class, 'index'])->name('help.index');

    // Ctrl K search: JSON for the palette in the layout.
    Route::get('/search', SearchController::class)->middleware('throttle:120,1')->name('search');

    // Settings routes
    Route::get('/settings', [SettingsController::class, 'index'])->name('settings.index');
    Route::get('/settings/email-test', [EmailTestController::class, 'index'])->name('settings.email-test.index');
    Route::post('/settings/email-test/send', [EmailTestController::class, 'send'])->name('settings.email-test.send');
    Route::post('/settings/email-test/telegram', [EmailTestController::class, 'sendTelegram'])->name('settings.email-test.telegram');
    Route::patch('/settings/toggle-email', [SettingsController::class, 'toggleEmail'])->name('settings.toggle-email');
    Route::patch('/settings/toggle-notifications', [SettingsController::class, 'toggleNotifications'])->name('settings.toggle-notifications');
    Route::patch('/settings/monitoring', [SettingsController::class, 'updateMonitoringDefaults'])->name('settings.update-monitoring');
    Route::patch('/settings/environment-alerts/{environment}', [SettingsController::class, 'updateEnvironmentAlertPolicy'])->name('settings.update-environment-alert-policy');
    Route::patch('/settings/telegram-alert-routes', [SettingsController::class, 'updateTelegramAlertRoutes'])->name('settings.update-telegram-alert-routes');
    Route::patch('/settings/ops-board-idle-clock', [SettingsController::class, 'updateOpsBoardIdleClock'])->name('settings.update-ops-board-idle-clock');
    Route::patch('/settings/resolv', [SettingsController::class, 'updateResolvConnection'])->name('settings.update-resolv');
    Route::patch('/settings/github', [SettingsController::class, 'updateGitHubConnection'])->name('settings.update-github');
    Route::post('/settings/github/test', [SettingsController::class, 'testGitHubConnection'])->name('settings.test-github');
    Route::patch('/settings/theme', [SettingsController::class, 'updateTheme'])->name('settings.update-theme');
    // Generic route for future settings
    Route::patch('/settings/toggle/{field}', [SettingsController::class, 'toggleGeneric'])->name('settings.toggle-generic');

    // Old Telegram page URLs: they redirect to the Settings Telegram tab, which
    // saves through the /api/settings/telegram-configs routes below.
    Route::get('/settings/telegram', [TelegramSettingsController::class, 'configsIndex'])->name('settings.telegram');
    Route::get('/settings/telegram-configs', [TelegramSettingsController::class, 'configsIndex'])->name('settings.telegram-configs.index');
    Route::get('/settings/telegram-configs/create', [TelegramSettingsController::class, 'configsCreate'])->name('settings.telegram-configs.create');
    Route::get('/settings/telegram-configs/{telegramConfig}', [TelegramSettingsController::class, 'configsShow'])->name('settings.telegram-configs.show');
    Route::get('/settings/telegram-configs/{telegramConfig}/edit', [TelegramSettingsController::class, 'configsEdit'])->name('settings.telegram-configs.edit');

    // Telegram configuration API routes
    Route::get('/api/settings/telegram-configs', [TelegramSettingsController::class, 'getConfigs'])->name('api.settings.telegram-configs');
    Route::post('/api/settings/telegram-configs', [TelegramSettingsController::class, 'createConfig'])->name('api.settings.telegram-configs.create');
    Route::patch('/api/settings/telegram-configs', [TelegramSettingsController::class, 'updateConfig'])->name('api.settings.telegram-configs.update');
    Route::patch('/api/settings/telegram-configs/toggle', [TelegramSettingsController::class, 'toggleConfig'])->name('api.settings.telegram-configs.toggle');
    Route::delete('/api/settings/telegram-configs', [TelegramSettingsController::class, 'deleteConfig'])->name('api.settings.telegram-configs.delete');
    Route::post('/api/settings/telegram-configs/webhook', [TelegramSettingsController::class, 'connectWebhook'])->name('api.settings.telegram-configs.webhook');

    // Monitored Sites routes
    Route::resource('monitored-sites', MonitoredSitesController::class)->parameters([
        'monitored-sites' => 'monitoredSite',
    ]);
    Route::patch('/monitored-sites/{monitoredSite}/toggle-active', [MonitoredSitesController::class, 'toggleActive'])->name('monitored-sites.toggle-active');
    Route::patch('/monitored-sites/{monitoredSite}/toggle-http-checks', [MonitoredSitesController::class, 'toggleHttpChecks'])->name('monitored-sites.toggle-http-checks');
    Route::patch('/monitored-sites/{monitoredSite}/toggle-beaconx-monitoring', [MonitoredSitesController::class, 'toggleBeaconXMonitoring'])->name('monitored-sites.toggle-beaconx-monitoring');
    Route::post('/monitored-sites/{monitoredSite}/check', [MonitoredSitesController::class, 'runCheck'])->middleware('throttle:site-check')->name('monitored-sites.check');
    Route::post('/monitored-sites/{monitoredSite}/acknowledge', [MonitoredSitesController::class, 'acknowledgeOutage'])->name('monitored-sites.acknowledge');
    Route::post('/monitored-sites/{monitoredSite}/maintenance-schedules', [MaintenanceSchedulesController::class, 'store'])->name('monitored-sites.maintenance-schedules.store');
    Route::patch('/monitored-sites/{monitoredSite}/maintenance-schedules/{schedule}/toggle', [MaintenanceSchedulesController::class, 'toggle'])->name('monitored-sites.maintenance-schedules.toggle');
    Route::delete('/monitored-sites/{monitoredSite}/maintenance-schedules/{schedule}', [MaintenanceSchedulesController::class, 'destroy'])->name('monitored-sites.maintenance-schedules.destroy');
    Route::patch('/monitored-sites/{monitoredSite}/cron-jobs/{cronJob}', CronJobSettingsController::class)->whereNumber('cronJob')->name('monitored-sites.cron-jobs.update');
    Route::post('/monitored-sites/{monitoredSite}/regenerate-api-token', [MonitoredSitesController::class, 'regenerateApiToken'])->name('monitored-sites.regenerate-api-token');
    Route::patch('/monitored-sites/{monitoredSiteId}/restore', [MonitoredSitesController::class, 'restore'])->name('monitored-sites.restore');
    Route::delete('/monitored-sites/{monitoredSiteId}/force-delete', [MonitoredSitesController::class, 'forceDelete'])->name('monitored-sites.force-delete');
    Route::get('/monitored-sites/export/csv', [MonitoredSitesController::class, 'export'])->name('monitored-sites.export');

    // ISP routes
    Route::resource('isps', IspController::class)->parameters([
        'isps' => 'isp',
    ]);
    Route::patch('/isps/{isp}/toggle-active', [IspController::class, 'toggleActive'])->name('isps.toggle-active');
    Route::patch('/isps/{isp}/notifications/{notification}/reference', IspNotificationReferenceController::class)->name('isps.notifications.reference');
    Route::patch('/isps/{ispId}/restore', [IspController::class, 'restore'])->name('isps.restore');
    Route::delete('/isps/{ispId}/force-delete', [IspController::class, 'forceDelete'])->name('isps.force-delete');
    Route::get('/isps/export/csv', [IspController::class, 'export'])->name('isps.export');

    // Servers the monitored systems are hosted on
    Route::patch('/servers/{serverId}/restore', [ServerController::class, 'restore'])->name('servers.restore');
    Route::patch('/servers/{server}/systems/{monitoredSystem}', [ServerController::class, 'assignSystem'])->name('servers.assign-system');
    Route::patch('/servers/{server}/reported-specs', [ServerController::class, 'applyReportedSpecs'])->name('servers.apply-reported-specs');
    Route::resource('servers', ServerController::class);

    // Scheduled Tasks routes
    Route::resource('scheduled-tasks', ScheduledTasksController::class)->parameters([
        'scheduled-tasks' => 'scheduledTask',
    ]);
    Route::patch('/scheduled-tasks/{scheduledTask}/toggle-enabled', [ScheduledTasksController::class, 'toggleEnabled'])->name('scheduled-tasks.toggle-enabled');
    Route::post('/scheduled-tasks/{scheduledTask}/execute', [ScheduledTasksController::class, 'execute'])->name('scheduled-tasks.execute');
    Route::patch('/scheduled-tasks/{scheduledTask}/restore', [ScheduledTasksController::class, 'restore'])->name('scheduled-tasks.restore');
    Route::delete('/scheduled-tasks/{scheduledTask}/force-delete', [ScheduledTasksController::class, 'forceDelete'])->name('scheduled-tasks.force-delete');

    // Role Management routes (admin only)
    Route::get('/roles/export/csv', [RoleController::class, 'export'])->name('roles.export');
    Route::post('/roles/bulk-action', [RoleController::class, 'bulkAction'])->name('roles.bulk-action');
    Route::patch('/roles/{role}/permissions', [RoleController::class, 'updatePermissions'])->name('roles.update-permissions');
    Route::patch('/roles/{role}/restore', [RoleController::class, 'restore'])->name('roles.restore');
    Route::delete('/roles/{role}/force-delete', [RoleController::class, 'forceDelete'])->name('roles.force-delete');
    Route::get('/roles/statistics', [RoleController::class, 'statistics'])->name('roles.statistics');
    Route::get('/roles/search', [RoleController::class, 'search'])->name('roles.search');
    Route::get('/roles/compare', [RoleController::class, 'compare'])->name('roles.compare');
    Route::get('/audit-log', [AuditLogController::class, 'index'])->name('audit-log.index');
    Route::resource('roles', RoleController::class);

    // User Management routes (admin only)
    Route::get('/users/export/csv', [UserManagementController::class, 'export'])->name('users.export');
    Route::post('/users/bulk-action', [UserManagementController::class, 'bulkAction'])->name('users.bulk-action');
    Route::patch('/users/{user}/roles', [UserManagementController::class, 'updateRoles'])->name('users.update-roles');
    Route::patch('/users/{user}/toggle-status', [UserManagementController::class, 'toggleStatus'])->name('users.toggle-status');
    Route::resource('users', UserManagementController::class);

    // Error records are written by the monitors; the UI only lists them.
    Route::resource('errors', ErrorsController::class)->only('index');

});

// ─── Test Email Routes (local dev only) ──────────────────────────────────────
if (app()->environment('local')) {
    Route::prefix('email-test')->name('email-test.')->group(function () {

        Route::get('/', function () {
            $token = csrf_token();
            // Everything echoed into this hand-built page is escaped: the flash message
            // repeats the submitted address, and RFC email syntax allows <, > and quotes.
            $mailer = e(config('mail.default'));
            $host = e(config('mail.mailers.'.config('mail.default').'.host', 'n/a'));

            $resourceScenarios = [
                'cpu-critical' => 'CPU Critical (91%)',
                'ram-warning' => 'RAM Warning (77%)',
                'disk-low' => 'Disk Low (52%)',
                'cpu-ram' => 'CPU + RAM',
                'all-metrics' => 'All Three Metrics',
                'all-critical' => 'All Critical (90%+)',
                'multi-server' => '3 Servers (mixed alerts)',
            ];

            $simpleEmails = [
                ['key' => 'site-down', 'name' => 'Site Down Alert'],
                ['key' => 'site-up',   'name' => 'Site Up / Recovery Alert'],
                ['key' => 'welcome',   'name' => 'Welcome Email'],
            ];

            $simpleRows = implode('', array_map(fn ($e) => "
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

            $resourceRows = implode('', array_map(fn ($label, $key) => "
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

            $flash = session('success') ? "<div style='background:#d1fae5;border:1px solid #6ee7b7;padding:12px 16px;border-radius:6px;margin-bottom:20px;color:#065f46'>".e(session('success')).'</div>' : '';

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

        Route::post('/site-down', function (Request $r) {
            $r->validate(['to' => 'required|email']);
            $site = new MonitoredSystem([
                'name' => 'Production API',
                'url' => 'https://api.example.com',
                'status' => 'down',
                'consecutive_failures' => 5,
                'last_checked_at' => now()->subMinutes(3),
                'last_downtime_at' => now()->subMinutes(12),
                'is_online' => false,
            ]);
            Mail::to($r->to)->send(new SiteDownAlert($site));

            return back()->with('success', "Site Down Alert sent to {$r->to}");
        })->name('site-down');

        Route::post('/site-up', function (Request $r) {
            $r->validate(['to' => 'required|email']);
            $site = new MonitoredSystem([
                'name' => 'Production API',
                'url' => 'https://api.example.com',
                'status' => 'up',
                'last_checked_at' => now(),
                'last_downtime_at' => now()->subMinutes(47),
                'is_online' => true,
                'response_times' => [210, 195, 230, 205, 188],
            ]);
            Mail::to($r->to)->send(new SiteUpAlert($site));

            return back()->with('success', "Site Up Alert sent to {$r->to}");
        })->name('site-up');

        Route::post('/welcome', function (Request $r) {
            $r->validate(['to' => 'required|email']);
            $user = new User(['name' => 'Jane Doe', 'email' => $r->to]);
            $user->created_at = now();
            Mail::to($r->to)->send(new WelcomeEmail($user, 'Temp@Pass123!'));

            return back()->with('success', "Welcome Email sent to {$r->to}");
        })->name('welcome');

        Route::post('/resource-threshold', function (Request $r) {
            $r->validate(['to' => 'required|email', 'scenario' => 'required|string']);

            $server1 = new MonitoredSystem(['name' => 'Web Server 01', 'url' => 'https://server01.example.com']);
            $server2 = new MonitoredSystem(['name' => 'Database Server', 'url' => 'https://db.example.com']);
            $server3 = new MonitoredSystem(['name' => 'Cache Server',    'url' => 'https://cache.example.com']);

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
            Mail::to($r->to)->send(new ResourceThresholdAlert($servers));

            return back()->with('success', "Resource Threshold Alert ({$r->scenario}) sent to {$r->to}");
        })->name('resource-threshold');

    });
}

// ─────────────────────────────────────────────────────────────────────────────
// Alert sounds
// An alert sound's file: for the Settings preview and the Ops Board TV, so outside /settings.
Route::middleware(['auth', 'verified'])->get('/alert-sounds/{alertSound}/file', [AlertSoundsController::class, 'file'])
    ->name('alert-sounds.file');

// Settings > Alert sounds: the Ops Board TV's sound library.
Route::middleware(['auth', 'verified'])->prefix('settings/alert-sounds')->name('settings.alert-sounds.')->group(function () {
    Route::get('/', [AlertSoundsController::class, 'index'])->name('index');
    Route::post('/', [AlertSoundsController::class, 'store'])->name('store');
    Route::put('/events', [AlertSoundsController::class, 'updateEvents'])->name('events.update');
    Route::patch('/switch', [AlertSoundsController::class, 'toggleSounds'])->name('switch');
    Route::put('/{alertSound}', [AlertSoundsController::class, 'update'])->name('update')->whereNumber('alertSound');
    Route::delete('/{alertSound}', [AlertSoundsController::class, 'destroy'])->name('destroy');
    Route::patch('/{alertSound}/restore', [AlertSoundsController::class, 'restore'])->name('restore')->withTrashed();
});

// ─────────────────────────────────────────────────────────────────────────────
// Email Mailboxes
Route::middleware(['auth', 'verified'])->prefix('settings/email-mailboxes')->name('settings.email-mailboxes.')->group(function () {
    Route::get('/', [EmailMailboxesController::class, 'index'])->name('index');
    Route::get('/create', [EmailMailboxesController::class, 'create'])->name('create');
    Route::post('/', [EmailMailboxesController::class, 'store'])->name('store');
    Route::get('/{emailMailbox}', [EmailMailboxesController::class, 'show'])->name('show');
    Route::get('/{emailMailbox}/edit', [EmailMailboxesController::class, 'edit'])->name('edit');
    Route::put('/{emailMailbox}', [EmailMailboxesController::class, 'update'])->name('update');
    Route::delete('/{emailMailbox}', [EmailMailboxesController::class, 'destroy'])->name('destroy');
    Route::patch('/{id}/restore', [EmailMailboxesController::class, 'restore'])->name('restore');
    Route::delete('/{id}/force', [EmailMailboxesController::class, 'forceDelete'])->name('force-delete');
    Route::patch('/{emailMailbox}/toggle-active', [EmailMailboxesController::class, 'toggleActive'])->name('toggle-active');
    Route::post('/{emailMailbox}/test-connection', [EmailMailboxesController::class, 'testConnection'])->name('test-connection');
    // Routing rules nested under mailbox
    Route::post('/{emailMailbox}/rules', [EmailRoutingRulesController::class, 'store'])->name('rules.store');
    Route::put('/{emailMailbox}/rules/{rule}', [EmailRoutingRulesController::class, 'update'])->name('rules.update');
    Route::delete('/{emailMailbox}/rules/{rule}', [EmailRoutingRulesController::class, 'destroy'])->name('rules.destroy');
    Route::patch('/{emailMailbox}/rules/reorder', [EmailRoutingRulesController::class, 'reorder'])->name('rules.reorder');
});

require __DIR__.'/auth.php';
