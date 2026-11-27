<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

function listSite(string $name, array $state = []): MonitoredSystem
{
    return MonitoredSystem::factory()->create([
        'name' => $name,
        'is_active' => true,
        'is_online' => true,
        'status' => 'Up',
        'enable_beaconx_monitoring' => false,
        ...$state,
    ]);
}

it('lists down sites first, then healthy, paused and deleted ones', function () {
    $this->seed(RolePermissionSeeder::class);

    listSite('Alpha');
    listSite('Delta');
    listSite('Zulu', ['is_online' => false, 'status' => 'Down']);
    listSite('Bravo', ['is_active' => false]);
    listSite('Charlie')->delete();

    $this->actingAs(tap(User::factory()->create())->assignRole('viewer'))
        ->get(route('monitored-sites.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('sites', fn ($sites) => collect($sites)->pluck('name')->all() === ['Zulu', 'Alpha', 'Delta', 'Bravo', 'Charlie']));
});

it('loads 30 days of status per site after the list, skipping deleted sites', function () {
    $this->seed(RolePermissionSeeder::class);
    $live = listSite('Alpha');
    $gone = tap(listSite('Gone'))->delete();

    $this->actingAs(tap(User::factory()->create())->assignRole('viewer'))
        ->get(route('monitored-sites.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->missing('dailyStatus')
            ->loadDeferredProps(fn (AssertableInertia $reload) => $reload
                ->has("dailyStatus.{$live->id}", 30)
                ->missing("dailyStatus.{$gone->id}")
                ->where("dailyStatus.{$live->id}.29.date", now()->toDateString())));
});
