<?php

declare(strict_types=1);

namespace App\Providers;

use App\Enums\Permission;
use App\Models\Alert;
use App\Models\AlertSound;
use App\Models\Error;
use App\Models\Isp;
use App\Models\MonitoredSystem;
use App\Models\Role;
use App\Models\ScheduledTask;
use App\Models\Server;
use App\Models\User;
use App\Policies\AlertPolicy;
use App\Policies\AlertSoundPolicy;
use App\Policies\ErrorPolicy;
use App\Policies\IspPolicy;
use App\Policies\MonitoredSystemPolicy;
use App\Policies\RolePolicy;
use App\Policies\ScheduledTaskPolicy;
use App\Policies\ServerPolicy;
use App\Policies\UserPolicy;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Gate;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * The model to policy mappings for the application.
     *
     * @var array<class-string, class-string>
     */
    protected $policies = [
        MonitoredSystem::class => MonitoredSystemPolicy::class,
        Alert::class => AlertPolicy::class,
        Error::class => ErrorPolicy::class,
        Isp::class => IspPolicy::class,
        Server::class => ServerPolicy::class,
        ScheduledTask::class => ScheduledTaskPolicy::class,
        User::class => UserPolicy::class,
        Role::class => RolePolicy::class,
        AlertSound::class => AlertSoundPolicy::class,
    ];

    /**
     * Register any authentication / authorization services.
     */
    public function boot(): void
    {
        $this->registerPolicies();

        // Abilities with no backing model. checkPermissionTo() denies (rather than
        // throwing a 500) if the permission row is missing.
        Gate::define('view-system-settings', fn (User $user): bool => $user->checkPermissionTo(Permission::ViewSystemSettings->value));
        Gate::define('update-system-settings', fn (User $user): bool => $user->checkPermissionTo(Permission::UpdateSystemSettings->value));
        Gate::define('view-ops-board', fn (User $user): bool => $user->checkPermissionTo(Permission::ViewOpsBoard->value));
        Gate::define('manage-resolv-tickets', fn (User $user): bool => $user->checkPermissionTo(Permission::ManageResolvTickets->value));
        Gate::define('view-repos', fn (User $user): bool => $user->checkPermissionTo(Permission::ViewRepos->value));
        Gate::define('view-security', fn (User $user): bool => $user->checkPermissionTo(Permission::ViewSecurity->value));
        Gate::define('view-security-alerts', fn (User $user): bool => $user->checkPermissionTo(Permission::ViewSecurityAlerts->value));
        Gate::define('view-audit-log', fn (User $user): bool => $user->checkPermissionTo(Permission::ViewAuditLog->value));
        Gate::define('view-dashboard', fn (User $user): bool => $user->checkPermissionTo(Permission::ViewDashboard->value));
    }
}
