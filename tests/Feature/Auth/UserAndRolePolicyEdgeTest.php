<?php

declare(strict_types=1);

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->seed(RolePermissionSeeder::class));

function memberOf(string $role, array $attributes = []): User
{
    return tap(User::factory()->create($attributes + ['is_active' => true]))->assignRole($role);
}

function userWithPermissions(string ...$permissions): User
{
    return tap(User::factory()->create(['is_active' => true]))->givePermissionTo($permissions);
}

it('lets every user view and edit their own account', function () {
    $viewer = memberOf('viewer');

    expect($viewer->can('view', $viewer))->toBeTrue()
        ->and($viewer->can('update', $viewer))->toBeTrue()
        ->and($viewer->can('view', memberOf('viewer')))->toBeFalse();
});

it('stops anyone, admins included, deleting or deactivating their own account', function (string $role) {
    $user = memberOf($role);

    expect($user->can('delete', $user))->toBeFalse()
        ->and($user->can('forceDelete', $user))->toBeFalse()
        ->and($user->can('toggleStatus', $user))->toBeFalse();
})->with(['viewer', 'manager', 'admin']);

it('still lets admins delete or deactivate other accounts and change their own roles', function () {
    $admin = memberOf('admin');
    $other = memberOf('viewer');

    expect($admin->can('delete', $other))->toBeTrue()
        ->and($admin->can('toggleStatus', $other))->toBeTrue()
        ->and($admin->can('manageRoles', $admin))->toBeTrue();
});

it('needs update users to activate or deactivate someone else', function () {
    $other = memberOf('viewer');

    expect(memberOf('manager')->can('toggleStatus', $other))->toBeFalse()
        ->and(userWithPermissions('update users')->can('toggleStatus', $other))->toBeTrue();
});

it('refuses a self-deactivation request, admin or not', function (string $role) {
    $user = memberOf($role);
    memberOf('admin'); // so the last-admin guard is not what stops it

    $this->actingAs($user)->patch(route('users.toggle-status', $user))->assertForbidden();
    $this->actingAs($user)->post(route('users.bulk-action'), ['action' => 'deactivate', 'user_ids' => [$user->id]])
        ->assertForbidden();

    expect($user->fresh()->is_active)->toBeTrue();
})->with(['viewer', 'admin']);

it('refuses to deactivate the last active admin', function () {
    User::role('admin')->update(['is_active' => false]); // e.g. the seeded demo admin
    $admin = memberOf('admin');
    $operator = userWithPermissions('view users', 'update users');

    $this->actingAs($operator)->patch(route('users.toggle-status', $admin))->assertSessionHasErrors('status');
    $this->actingAs($operator)->post(route('users.bulk-action'), ['action' => 'deactivate', 'user_ids' => [$admin->id]])
        ->assertSessionHasErrors('bulk_action');

    expect($admin->fresh()->is_active)->toBeTrue();
});

it('deactivates an admin while another admin stays active', function () {
    $admin = memberOf('admin');
    memberOf('admin');
    $operator = userWithPermissions('view users', 'update users');

    $this->actingAs($operator)->patch(route('users.toggle-status', $admin))->assertSessionHasNoErrors();

    expect($admin->fresh()->is_active)->toBeFalse();
});

it('only allows deleting a role that is not admin and has no users', function () {
    $user = userWithPermissions('delete roles');
    $empty = Role::create(['name' => 'auditor', 'guard_name' => 'web']);
    $inUse = Role::create(['name' => 'support', 'guard_name' => 'web']);
    memberOf('support');

    expect($user->can('delete', $empty))->toBeTrue()
        ->and($user->can('delete', $inUse))->toBeFalse()
        ->and($user->can('delete', Role::findByName('admin')))->toBeFalse()
        ->and($user->can('forceDelete', $inUse))->toBeFalse();
});

it('keeps the admin role even when an admin asks to delete it', function () {
    $this->actingAs(memberOf('admin'))
        ->delete(route('roles.destroy', Role::findByName('admin')))
        ->assertSessionHasErrors('delete');

    expect(Role::where('name', 'admin')->exists())->toBeTrue();
});
