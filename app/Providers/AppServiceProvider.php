<?php

namespace App\Providers;

use App\Models\EmailMailbox;
use App\Models\EmailRoutingRule;
use App\Policies\EmailMailboxPolicy;
use App\Policies\EmailRoutingRulePolicy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Spatie\Permission\Models\Role;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Vite::prefetch(concurrency: 3);

        // Rolling back or refreshing would run old down() methods that drop history
        // tables (e.g. health_logs), so these commands must never run in production.
        DB::prohibitDestructiveCommands($this->app->isProduction());

        // Use our custom Role model with Spatie Permission
        config(['permission.models.role' => \App\Models\Role::class]);

        Gate::policy(EmailMailbox::class, EmailMailboxPolicy::class);
        Gate::policy(EmailRoutingRule::class, EmailRoutingRulePolicy::class);
    }
}
