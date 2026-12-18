<?php

declare(strict_types=1);

use App\Enums\Permission;
use App\Models\MonitoredSystem;
use App\Models\Role;
use App\Models\User;
use App\Services\Access\PermissionCatalog;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

const SITE_ACTIONS = [
    'manageMaintenance' => Permission::ManageMaintenance,
    'runCheck' => Permission::RunSiteChecks,
    'notifyIsp' => Permission::NotifyIsps,
    'manageOutageTicket' => Permission::ManageOutageTickets,
    'manageCronJobs' => Permission::ManageCronJobs,
];

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->site = MonitoredSystem::factory()->create();
    $this->userWith = function (Permission ...$permissions): User {
        $user = User::factory()->create();
        $user->givePermissionTo([Permission::ViewMonitoredSystems->value, ...array_map(fn (Permission $p) => $p->value, $permissions)]);

        return $user;
    };
});

it('allows each site action with its own permission, without editing the site', function (string $ability, Permission $permission) {
    $user = ($this->userWith)($permission);

    expect($user->can($ability, $this->site))->toBeTrue()
        ->and($user->can('update', $this->site))->toBeFalse();
})->with(collect(SITE_ACTIONS)->map(fn (Permission $p, string $ability) => [$ability, $p])->all());

it('no longer gives the site actions with editing alone', function (string $ability) {
    expect(($this->userWith)(Permission::UpdateMonitoredSystems)->can($ability, $this->site))->toBeFalse();
})->with(array_keys(SITE_ACTIONS));

it('lets someone with only manage maintenance add a schedule', function () {
    $this->actingAs(($this->userWith)(Permission::ManageMaintenance))
        ->post(route('monitored-sites.maintenance-schedules.store', $this->site), [
            'days' => [1], 'starts_at' => '02:00', 'duration_minutes' => 30,
        ])
        ->assertRedirect();

    expect($this->site->maintenanceSchedules()->count())->toBe(1);

    $this->actingAs(($this->userWith)(Permission::UpdateMonitoredSystems))
        ->post(route('monitored-sites.maintenance-schedules.store', $this->site), [
            'days' => [1], 'starts_at' => '03:00', 'duration_minutes' => 30,
        ])
        ->assertForbidden();
});

it('tells the site page what the person may do', function () {
    $this->actingAs(($this->userWith)(Permission::ManageCronJobs))
        ->get(route('monitored-sites.show', $this->site))
        ->assertInertia(fn (Assert $page) => $page
            ->where('canEditSite', false)
            ->where('canManageCronJobs', true)
            ->where('canManageMaintenance', false));
});

it('gives the managers the new permissions, and describes them', function () {
    $manager = Role::findByName('manager');

    foreach (SITE_ACTIONS as $permission) {
        expect($manager->hasPermissionTo($permission->value))->toBeTrue()
            ->and(PermissionCatalog::PERMISSIONS)->toHaveKey($permission->value);
    }
});

it('grants the new permissions to every role that could edit sites when migrated', function () {
    $migration = require database_path('migrations/2026_12_18_000013_create_site_action_permissions.php');
    $migration->down();

    $editor = Role::create(['name' => 'editor', 'guard_name' => 'web']);
    $editor->givePermissionTo(Permission::UpdateMonitoredSystems->value);
    $reader = Role::create(['name' => 'reader', 'guard_name' => 'web']);
    $reader->givePermissionTo(Permission::ViewMonitoredSystems->value);

    $migration->up();

    foreach (SITE_ACTIONS as $permission) {
        expect($editor->fresh()->hasPermissionTo($permission->value))->toBeTrue()
            ->and($reader->fresh()->hasPermissionTo($permission->value))->toBeFalse();
    }
});
