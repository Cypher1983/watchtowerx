<?php

declare(strict_types=1);

use App\Enums\Permission;
use App\Models\AlertSound;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->sound = AlertSound::factory()->create();
});

it('lets only holders of manage alert sounds manage them', function () {
    $user = User::factory()->create();

    expect($user->can('manage', AlertSound::class))->toBeFalse()
        ->and($user->can('update', $this->sound))->toBeFalse();

    $user->givePermissionTo(Permission::ManageAlertSounds->value);

    expect($user->fresh()->can('manage', AlertSound::class))->toBeTrue()
        ->and($user->fresh()->can('create', AlertSound::class))->toBeTrue()
        ->and($user->fresh()->can('delete', $this->sound))->toBeTrue();
});

it('keeps managing sounds from managers and viewers by default', function (string $role) {
    $user = tap(User::factory()->create())->assignRole($role);

    expect($user->can('manage', AlertSound::class))->toBeFalse();
})->with(['manager', 'viewer']);

it('lets Ops Board watchers play sounds, as the TV does', function () {
    $user = User::factory()->create();

    expect($user->can('play', $this->sound))->toBeFalse();

    $user->givePermissionTo(Permission::ViewOpsBoard->value);

    expect($user->fresh()->can('play', $this->sound))->toBeTrue();
});

it('shares whether the user may manage sounds', function () {
    $admin = tap(User::factory()->create())->assignRole('admin');

    $this->actingAs($admin)->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page->where('auth.user.can.manageAlertSounds', true));
});
