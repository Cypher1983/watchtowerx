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
                'auth.user.permissions' => method_exists($user, 'getAllPermissions') ? $user->getAllPermissions()->pluck('name') : collect(),
                'auth.user.roles' => method_exists($user, 'getRoleNames') ? $user->getRoleNames() : collect(),
                'auth.user.can' => [
                    'viewMonitoredSites' => Gate::forUser($user)->allows('viewAny', \App\Models\MonitoredSystem::class),
                    'manageMonitoredSites' => Gate::forUser($user)->allows('create', \App\Models\MonitoredSystem::class),
                    'viewAlerts' => Gate::forUser($user)->allows('viewAny', \App\Models\Alert::class),
                    'manageAlerts' => Gate::forUser($user)->allows('create', \App\Models\Alert::class),
                    'viewScheduledTasks' => Gate::forUser($user)->allows('viewAny', \App\Models\ScheduledTask::class),
                    'manageScheduledTasks' => Gate::forUser($user)->allows('create', \App\Models\ScheduledTask::class),
                    'viewTelegramActivities' => Gate::forUser($user)->allows('viewAny', \App\Models\MonitoredSystem::class),
                    'manageRoles' => (method_exists($user, 'hasPermissionTo') && $user->hasPermissionTo('manage roles')) || 
                                   (method_exists($user, 'hasRole') && $user->hasRole('admin')),
                    'manageUsers' => (method_exists($user, 'hasPermissionTo') && $user->hasPermissionTo('manage users')) || 
                                   (method_exists($user, 'hasRole') && $user->hasRole('admin')),
                    'isAdmin' => method_exists($user, 'hasRole') && $user->hasRole('admin'),
                    'isManager' => method_exists($user, 'hasRole') && $user->hasRole('manager'),
                    'isViewer' => method_exists($user, 'hasRole') && $user->hasRole('viewer'),
                ]
            ]);
        }

        return $next($request);
    }
}
