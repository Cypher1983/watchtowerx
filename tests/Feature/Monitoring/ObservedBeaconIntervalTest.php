<?php

declare(strict_types=1);

use App\Models\HealthLog;
use App\Models\MonitoredSystem;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function beaconsEvery(MonitoredSystem $system, int $seconds, int $count): void
{
    for ($i = $count; $i >= 1; $i--) {
        HealthLog::factory()->create([
            'monitored_system_id' => $system->id,
            'created_at' => now()->subSeconds($i * $seconds),
        ]);
    }
}

it('reports the median gap between recent beacons, ignoring a one-off outage', function () {
    $system = MonitoredSystem::factory()->create();
    beaconsEvery($system, 60, 10);
    HealthLog::factory()->create(['monitored_system_id' => $system->id, 'created_at' => now()->addHours(2)]);

    expect($system->observedBeaconIntervalSeconds())->toBe(60);
});

it('has no observed interval with fewer than three beacons', function () {
    $system = MonitoredSystem::factory()->create();
    beaconsEvery($system, 60, 2);

    expect($system->observedBeaconIntervalSeconds())->toBeNull();
});

it('passes the observed interval and global threshold to the edit page', function () {
    $this->seed(RolePermissionSeeder::class);
    $admin = tap(User::factory()->create())->assignRole('admin');
    // Prod system 34: an agent on a 5-minute cadence against the 5-minute default.
    $system = MonitoredSystem::factory()->create(['enable_beaconx_monitoring' => true]);
    beaconsEvery($system, 300, 6);

    $this->actingAs($admin)->get(route('monitored-sites.edit', $system))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('observedBeaconIntervalSeconds', 300)
            ->where('globalBeaconSilenceThresholdMinutes', 5));
});
