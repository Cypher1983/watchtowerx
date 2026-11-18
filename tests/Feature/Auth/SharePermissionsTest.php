<?php

declare(strict_types=1);

use App\Http\Middleware\SharePermissions;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    // The base TestCase bypasses this middleware; re-enable it for these tests.
    $this->withMiddleware([SharePermissions::class]);
});

it('shares flags that mirror the abilities guarding each page', function () {
    $viewer = tap(User::factory()->create())->assignRole('viewer');

    $this->actingAs($viewer)->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('auth.user.can.viewTelegramActivities', true)
            ->where('auth.user.can.viewSystemSettings', true)
            ->where('auth.user.can.updateSystemSettings', false)
            ->where('auth.user.can.manageRoles', false)
            ->where('auth.user.can.manageUsers', false)
            ->where('auth.user.can.isViewer', true));
});

it('shows admin links to admins', function () {
    $admin = tap(User::factory()->create())->assignRole('admin');

    $this->actingAs($admin)->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('auth.user.can.manageRoles', true)
            ->where('auth.user.can.manageUsers', true));
});

it('does not 500 when a legacy permission row is missing', function () {
    Permission::whereIn('name', ['manage roles', 'manage users', 'view system settings'])->delete();
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $viewer = tap(User::factory()->create())->assignRole('viewer');

    $this->actingAs($viewer)->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('auth.user.can.viewSystemSettings', false));
});
