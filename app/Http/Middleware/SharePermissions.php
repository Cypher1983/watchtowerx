<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\Permission;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Inertia\Inertia;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

class SharePermissions
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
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
                    'viewMonitoredSites' => $gate->allows('viewAny', \App\Models\MonitoredSystem::class),
                    'manageMonitoredSites' => $gate->allows('create', \App\Models\MonitoredSystem::class),
                    'viewAlerts' => $gate->allows('viewAny', \App\Models\Alert::class),
                    'manageAlerts' => $gate->allows('create', \App\Models\Alert::class),
                    // The ability takes a site but does not look at it; an unsaved one will do.
                    'acknowledgeOutages' => $gate->allows('acknowledgeOutage', new \App\Models\MonitoredSystem),
                    'runSiteChecks' => $gate->allows('runCheck', new \App\Models\MonitoredSystem),
                    'viewScheduledTasks' => $gate->allows('viewAny', \App\Models\ScheduledTask::class),
                    'manageScheduledTasks' => $gate->allows('create', \App\Models\ScheduledTask::class),
                    'viewErrors' => $gate->allows('viewAny', \App\Models\Error::class),
                    'manageErrors' => $gate->allows('create', \App\Models\Error::class),
                    'viewTelegramActivities' => $gate->allows('viewAny', \App\Models\TelegramActivity::class),
                    'viewIsps' => $gate->allows('viewAny', \App\Models\Isp::class),
                    'manageIsps' => $gate->allows('create', \App\Models\Isp::class),
                    'viewServers' => $gate->allows('viewAny', \App\Models\Server::class),
                    'manageServers' => $gate->allows('create', \App\Models\Server::class),
                    'viewTelegramSettings' => $gate->allows('viewAny', \App\Models\TelegramConfig::class),
                    'manageTelegramSettings' => $gate->allows('create', \App\Models\TelegramConfig::class),
                    'manageRoles' => $gate->allows('viewAny', \App\Models\Role::class),
                    'manageUsers' => $gate->allows('viewAny', \App\Models\User::class),
                    'viewSystemSettings' => $user->checkPermissionTo(Permission::ViewSystemSettings->value),
                    'updateSystemSettings' => $user->checkPermissionTo(Permission::UpdateSystemSettings->value),
                    'viewOpsBoard' => $gate->allows('view-ops-board'),
                    'manageAlertSounds' => $gate->allows('manage', \App\Models\AlertSound::class),
                    'viewRepos' => $gate->allows('view-repos'),
                    'viewSecurityAlerts' => $gate->allows('view-security-alerts'),
                    'isAdmin' => $user->hasRole('admin'),
                    'isManager' => $user->hasRole('manager'),
                    'isViewer' => $user->hasRole('viewer'),
                ]
            ]);
        }

        return $next($request);
    }
}
