<?php

declare(strict_types=1);

use App\Enums\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);

    // A role manager: the viewer grants plus the right to edit role permissions.
    $this->roleManagerRole = Role::create(['name' => 'role manager', 'guard_name' => 'web']);
    $this->roleManagerRole->syncPermissions([
        ...Role::findByName('viewer')->permissions->pluck('name'),
        Permission::ManageRolePermissions->value,
        Permission::ViewRoles->value,
        Permission::UpdateRoles->value,
    ]);
    $this->roleManager = tap(User::factory()->create())->assignRole('role manager');

    // A user manager: the viewer grants plus the right to assign roles.
    $this->userManagerRole = Role::create(['name' => 'user manager', 'guard_name' => 'web']);
    $this->userManagerRole->syncPermissions([
        ...Role::findByName('viewer')->permissions->pluck('name'),
        Permission::ViewUsers->value,
        Permission::UpdateUsers->value,
        Permission::CreateUsers->value,
        Permission::ManageUserRoles->value,
    ]);
    $this->userManager = tap(User::factory()->create())->assignRole('user manager');

    $this->admin = tap(User::factory()->create())->assignRole('admin');
    $this->target = User::factory()->create();
});

describe('role permissions', function () {
    it('lets a role manager grant permissions they hold', function () {
        $viewer = Role::findByName('viewer');
        $permissions = [...$viewer->permissions->pluck('name'), Permission::ViewRoles->value];

        $this->actingAs($this->roleManager)
            ->patch(route('roles.update-permissions', $viewer), ['permissions' => $permissions])
            ->assertRedirect();

        expect($viewer->fresh()->hasPermissionTo(Permission::ViewRoles->value))->toBeTrue();
    });

    it('stops a role manager granting a permission they lack', function () {
        $viewer = Role::findByName('viewer');
        $permissions = [...$viewer->permissions->pluck('name'), Permission::DeleteUsers->value];

        $this->actingAs($this->roleManager)
            ->patch(route('roles.update-permissions', $viewer), ['permissions' => $permissions])
            ->assertForbidden();

        expect($viewer->fresh()->hasPermissionTo(Permission::DeleteUsers->value))->toBeFalse();
    });

    it('stops a role manager adding a permission to their own role', function () {
        $permissions = [...$this->roleManagerRole->permissions->pluck('name'), Permission::ManageUserRoles->value];

        $this->actingAs($this->roleManager)
            ->patch(route('roles.update-permissions', $this->roleManagerRole), ['permissions' => $permissions])
            ->assertForbidden();

        expect($this->roleManager->fresh()->can(Permission::ManageUserRoles->value))->toBeFalse();
    });

    it('stops a role manager removing a permission they lack', function () {
        $manager = Role::findByName('manager');
        $permissions = $manager->permissions->pluck('name')
            ->reject(fn (string $name) => $name === Permission::DeleteServers->value)
            ->values()->all();

        $this->actingAs($this->roleManager)
            ->patch(route('roles.update-permissions', $manager), ['permissions' => $permissions])
            ->assertForbidden();

        expect($manager->fresh()->hasPermissionTo(Permission::DeleteServers->value))->toBeTrue();
    });

    it('stops a role manager editing the admin role', function () {
        $admin = Role::findByName('admin');

        $this->actingAs($this->roleManager)
            ->patch(route('roles.update-permissions', $admin), ['permissions' => [Permission::ViewDashboard->value]])
            ->assertForbidden();

        expect($admin->fresh()->permissions)->toHaveCount(count(Permission::values()));
    });

    it('lets an admin grant any permission', function () {
        $viewer = Role::findByName('viewer');

        $this->actingAs($this->admin)
            ->patch(route('roles.update-permissions', $viewer), ['permissions' => [Permission::DeleteUsers->value]])
            ->assertRedirect();

        expect($viewer->fresh()->permissions->pluck('name')->all())->toBe([Permission::DeleteUsers->value]);
    });
});

describe('user roles', function () {
    it('lets a user manager give a role whose permissions they hold', function () {
        $this->actingAs($this->userManager)
            ->patch(route('users.update-roles', $this->target), ['roles' => ['viewer']])
            ->assertRedirect();

        expect($this->target->fresh()->hasRole('viewer'))->toBeTrue();
    });

    it('stops a user manager giving the admin role', function () {
        $this->actingAs($this->userManager)
            ->patch(route('users.update-roles', $this->target), ['roles' => ['admin']])
            ->assertForbidden();

        expect($this->target->fresh()->hasRole('admin'))->toBeFalse();
    });

    it('stops a user manager giving a role stronger than their own', function () {
        $this->actingAs($this->userManager)
            ->patch(route('users.update-roles', $this->target), ['roles' => ['manager']])
            ->assertForbidden();

        expect($this->target->fresh()->hasRole('manager'))->toBeFalse();
    });

    it('stops a user manager taking away a role stronger than their own', function () {
        $this->target->assignRole('manager');

        $this->actingAs($this->userManager)
            ->patch(route('users.update-roles', $this->target), ['roles' => []])
            ->assertForbidden();

        expect($this->target->fresh()->hasRole('manager'))->toBeTrue();
    });

    it('stops a user manager creating an admin', function () {
        $this->actingAs($this->userManager)
            ->post(route('users.store'), ['name' => 'New Admin', 'email' => 'new-admin@example.com', 'roles' => ['admin']])
            ->assertForbidden();

        expect(User::where('email', 'new-admin@example.com')->exists())->toBeFalse();
    });

    it('saves nothing when an update asks for a role stronger than their own', function () {
        $this->actingAs($this->userManager)
            ->put(route('users.update', $this->target), [
                'name' => 'Renamed', 'email' => $this->target->email, 'roles' => ['manager'],
            ])
            ->assertForbidden();

        expect($this->target->fresh())
            ->name->not->toBe('Renamed')
            ->hasRole('manager')->toBeFalse();
    });

    it('lets an admin give the admin role', function () {
        $this->actingAs($this->admin)
            ->patch(route('users.update-roles', $this->target), ['roles' => ['admin']])
            ->assertRedirect();

        expect($this->target->fresh()->hasRole('admin'))->toBeTrue();
    });
});
