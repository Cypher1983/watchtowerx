<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('counts only active sites that are offline', function () {
    MonitoredSystem::factory()->create(['is_active' => true, 'is_online' => false]);
    MonitoredSystem::factory()->create(['is_active' => true, 'is_online' => true]);
    MonitoredSystem::factory()->create(['is_active' => false, 'is_online' => false]);

    expect(MonitoredSystem::downNow()->count())->toBe(1);
});

it('shares the open incident count with people who can see sites', function () {
    $this->seed(RolePermissionSeeder::class);
    MonitoredSystem::factory()->create(['is_active' => true, 'is_online' => false]);

    $this->actingAs(tap(User::factory()->create())->assignRole('viewer'))
        ->get(route('profile.edit'))
        ->assertInertia(fn (Assert $page) => $page->where('openIncidents', 1));
});

it('hides the count from people who cannot see sites', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('profile.edit'))
        ->assertInertia(fn (Assert $page) => $page->where('openIncidents', null));
});
