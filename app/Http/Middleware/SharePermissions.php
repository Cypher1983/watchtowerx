<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\Permission;
use App\Models\Alert;
use App\Models\AlertSound;
use App\Models\Error;
use App\Models\Isp;
use App\Models\MonitoredSystem;
use App\Models\Role;
use App\Models\ScheduledTask;
use App\Models\Server;
use App\Models\TelegramActivity;
use App\Models\TelegramConfig;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class SharePermissions
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::check()) {
            $user = Auth::user();
            $gate = Gate::forUser($user);

            // Every flag mirrors the ability that guards the page it links to, so the UI
            // never shows a link that would 403, and a missing permission row cannot 500.
            Inertia::share([
                'auth.user.permissions' => $user->getAllPermissions()->pluck('name'),
                'auth.user.roles' => $user->getRoleNames(),
                'auth.user.can' => [
                    'viewMonitoredSites' => $gate->allows('viewAny', MonitoredSystem::class),
                    'manageMonitoredSites' => $gate->allows('create', MonitoredSystem::class),
                    'viewAlerts' => $gate->allows('viewAny', Alert::class),
                    'manageAlerts' => $gate->allows('create', Alert::class),
                    // The ability takes a site but does not look at it; an unsaved one will do.
                    'acknowledgeOutages' => $gate->allows('acknowledgeOutage', new MonitoredSystem),
                    'runSiteChecks' => $gate->allows('runCheck', new MonitoredSystem),
                    'viewScheduledTasks' => $gate->allows('viewAny', ScheduledTask::class),
                    'manageScheduledTasks' => $gate->allows('create', ScheduledTask::class),
                    'viewErrors' => $gate->allows('viewAny', Error::class),
                    'manageErrors' => $gate->allows('create', Error::class),
                    'viewTelegramActivities' => $gate->allows('viewAny', TelegramActivity::class),
                    'viewIsps' => $gate->allows('viewAny', Isp::class),
                    'manageIsps' => $gate->allows('create', Isp::class),
                    'viewServers' => $gate->allows('viewAny', Server::class),
                    'manageServers' => $gate->allows('create', Server::class),
                    'viewTelegramSettings' => $gate->allows('viewAny', TelegramConfig::class),
                    'manageTelegramSettings' => $gate->allows('create', TelegramConfig::class),
                    'manageRoles' => $gate->allows('viewAny', Role::class),
                    'manageUsers' => $gate->allows('viewAny', User::class),
                    'viewSystemSettings' => $user->checkPermissionTo(Permission::ViewSystemSettings->value),
                    'updateSystemSettings' => $user->checkPermissionTo(Permission::UpdateSystemSettings->value),
                    'viewOpsBoard' => $gate->allows('view-ops-board'),
                    'manageResolvTickets' => $gate->allows('manage-resolv-tickets'),
                    'manageAlertSounds' => $gate->allows('manage', AlertSound::class),
                    'viewRepos' => $gate->allows('view-repos'),
                    'viewSecurity' => $gate->allows('view-security'),
                    'viewSecurityAlerts' => $gate->allows('view-security-alerts'),
                    'viewAuditLog' => $gate->allows('view-audit-log'),
                ],
            ]);
        }

        return $next($request);
    }
}
