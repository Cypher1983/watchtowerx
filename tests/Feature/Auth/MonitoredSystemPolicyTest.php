<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->system = MonitoredSystem::factory()->create();
});

function userWithRole(string $role): User
{
    return tap(User::factory()->create())->assignRole($role);
}

it('lets managers restore but not force delete monitored systems', function () {
    $manager = userWithRole('manager');

    expect($manager->can('restore', $this->system))->toBeTrue()
        ->and($manager->can('forceDelete', $this->system))->toBeFalse();
});

it('lets admins force delete monitored systems', function () {
    expect(userWithRole('admin')->can('forceDelete', $this->system))->toBeTrue();
});

it('does not let viewers restore or force delete monitored systems', function () {
    $viewer = userWithRole('viewer');

    expect($viewer->can('restore', $this->system))->toBeFalse()
        ->and($viewer->can('forceDelete', $this->system))->toBeFalse();
});
