<?php

declare(strict_types=1);

use App\Enums\Permission as PermissionName;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

// Only the role, not RolePermissionSeeder: the seeder also creates a demo admin.
beforeEach(function () {
    Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);

    $this->admin = User::factory()->create();
    $this->admin->assignRole('admin');
});

// Admins can't delete themselves here (UserPolicy), so the guard matters when
// a non-admin with the delete permission targets the only admin.
it('refuses to delete the last admin from user management', function () {
    Permission::firstOrCreate(['name' => PermissionName::DeleteUsers->value, 'guard_name' => 'web']);
    $manager = User::factory()->create();
    $manager->givePermissionTo(PermissionName::DeleteUsers->value);

    $this->actingAs($manager)
        ->from(route('users.index'))
        ->delete(route('users.destroy', $this->admin))
        ->assertSessionHasErrors('delete')
        ->assertRedirect(route('users.index'));

    expect($this->admin->fresh())->not->toBeNull();
});

it('refuses to let the last admin delete their own account from my profile', function () {
    $this->actingAs($this->admin)
        ->from(route('my-profile.show'))
        ->delete(route('my-profile.destroy'), ['password' => 'password'])
        ->assertSessionHasErrors('password')
        ->assertRedirect(route('my-profile.show'));

    expect($this->admin->fresh())->not->toBeNull();
});
