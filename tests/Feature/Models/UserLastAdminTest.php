<?php

declare(strict_types=1);

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

// Only the role, not RolePermissionSeeder: the seeder also creates a demo admin.
beforeEach(function () {
    Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
});

it('treats the only admin as the last admin', function () {
    $admin = User::factory()->create();
    $admin->assignRole('admin');

    expect($admin->isLastAdmin())->toBeTrue();
});

it('does not treat an admin as the last admin when another admin exists', function () {
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    User::factory()->create()->assignRole('admin');

    expect($admin->isLastAdmin())->toBeFalse();
});

it('never treats a non-admin as the last admin', function () {
    $user = User::factory()->create();

    expect($user->isLastAdmin())->toBeFalse();
});
