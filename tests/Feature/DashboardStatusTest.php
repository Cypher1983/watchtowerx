<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->viewer = tap(User::factory()->create())->assignRole('viewer');
});

function dashboardSite(string $name, array $overrides = []): MonitoredSystem
{
    return MonitoredSystem::factory()->create([
        'name' => $name,
        'is_active' => true,
        'status' => 'Up',
        'is_online' => true,
        'enable_beaconx_monitoring' => false,
        ...$overrides,
    ]);
}

it('lists down sites first, then agent-pending ones, then the rest by name', function () {
    dashboardSite('Bravo');
    dashboardSite('Alpha');
    dashboardSite('Mike', ['enable_beaconx_monitoring' => true, 'last_beacon_at' => null]);
    dashboardSite('Zulu', ['status' => 'Down', 'is_online' => false, 'http_online' => false]);

    $this->actingAs($this->viewer)->get(route('dashboard'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('systems.0.name', 'Zulu')
            ->where('systems.1.name', 'Mike')
            ->where('systems.2.name', 'Alpha')
            ->where('systems.3.name', 'Bravo'));
});

it('counts the sites that are down right now and the paused ones', function () {
    dashboardSite('Up site');
    dashboardSite('Down one', ['status' => 'Down', 'is_online' => false, 'http_online' => false]);
    dashboardSite('Down two', ['status' => 'Down', 'is_online' => false, 'beacon_online' => false]);
    dashboardSite('Paused and down', ['is_active' => false, 'status' => 'Down', 'is_online' => false]);

    $this->actingAs($this->viewer)->get(route('dashboard'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('summary.down_now', 2)
            ->where('summary.paused_systems', 1)
            ->where('summary.total_systems', 3));
});
