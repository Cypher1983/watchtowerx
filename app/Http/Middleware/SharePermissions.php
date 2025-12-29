<?php

namespace App\Http\Middleware;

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

            // Share user permissions and roles with frontend
            Inertia::share([
                'auth.user.permissions' => $user->getAllPermissions()->pluck('name'),
                'auth.user.roles' => $user->getRoleNames(),
                'auth.user.can' => [
                    'viewMonitoredSites' => Gate::forUser($user)->allows('viewAny', \App\Models\MonitoredSystem::class),
                    'manageMonitoredSites' => Gate::forUser($user)->allows('create', \App\Models\MonitoredSystem::class),
                    'viewAlerts' => Gate::forUser($user)->allows('viewAny', \App\Models\Alert::class),
                    'manageAlerts' => Gate::forUser($user)->allows('create', \App\Models\Alert::class),
                    'viewScheduledTasks' => Gate::forUser($user)->allows('viewAny', \App\Models\ScheduledTask::class),
                    'manageScheduledTasks' => Gate::forUser($user)->allows('create', \App\Models\ScheduledTask::class),
                    'viewErrors' => Gate::forUser($user)->allows('viewAny', \App\Models\Error::class),
                    'manageErrors' => Gate::forUser($user)->allows('create', \App\Models\Error::class),
                    'viewTelegramActivities' => Gate::forUser($user)->allows('viewAny', \App\Models\MonitoredSystem::class),
                    'viewIsps' => Gate::forUser($user)->allows('viewAny', \App\Models\Isp::class),
                    'manageIsps' => Gate::forUser($user)->allows('create', \App\Models\Isp::class),
                    'viewTelegramSettings' => Gate::forUser($user)->allows('viewAny', \App\Models\TelegramConfig::class),
                    'manageTelegramSettings' => Gate::forUser($user)->allows('create', \App\Models\TelegramConfig::class),
                    'manageRoles' => $user->hasPermissionTo('manage roles') || $user->hasRole('admin'),
                    'manageUsers' => $user->hasPermissionTo('manage users') || $user->hasRole('admin'),
                    'viewSystemSettings' => $user->hasPermissionTo('view system settings') ?: false,
                    'updateSystemSettings' => $user->hasPermissionTo('update system settings') ?: false,
                    'isAdmin' => $user->hasRole('admin'),
                    'isManager' => $user->hasRole('manager'),
                    'isViewer' => $user->hasRole('viewer'),
                ]
            ]);
        }

        return $next($request);
    }
}
