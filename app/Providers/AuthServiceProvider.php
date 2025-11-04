<?php

namespace App\Providers;

use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Gate;
use App\Models\MonitoredSystem;
use App\Models\Alert;
use App\Models\Error;
use App\Models\Isp;
use App\Models\ScheduledTask;
use App\Models\User;
use App\Models\Role;
use App\Policies\MonitoredSystemPolicy;
use App\Policies\AlertPolicy;
use App\Policies\ErrorPolicy;
use App\Policies\IspPolicy;
use App\Policies\ScheduledTaskPolicy;
use App\Policies\UserPolicy;
use App\Policies\RolePolicy;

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
        ScheduledTask::class => ScheduledTaskPolicy::class,
        User::class => UserPolicy::class,
        Role::class => RolePolicy::class,
    ];

    /**
     * Register any authentication / authorization services.
     */
    public function boot(): void
    {
        $this->registerPolicies();

        // Additional Gates can be defined here if needed

        // Example: Define a gate for viewing system settings
        Gate::define('view-system-settings', function ($user) {
            return $user->hasPermissionTo('manage system settings');
        });

        // Example: Define a gate for exporting data
        Gate::define('export-data', function ($user) {
            return $user->hasAnyPermission(['export reports', 'manage system settings']);
        });
    }
}
