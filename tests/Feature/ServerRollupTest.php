<?php

declare(strict_types=1);

use App\Models\Alert;
use App\Models\MonitoredSystem;
use App\Models\Server;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->viewer = tap(User::factory()->create())->assignRole('viewer');
});

it('sums up each server\'s apps, beacons, cron jobs and recent alerts', function () {
    $server = Server::factory()->create(['name' => 'web-01']);
    $app = fn (array $attributes) => MonitoredSystem::factory()->create($attributes + [
        'server_id' => $server->id, 'is_active' => true, 'is_online' => true,
        'enable_beaconx_monitoring' => true, 'beacon_online' => true,
    ]);

    $shop = $app([]);
    $blog = $app(['is_online' => false, 'beacon_online' => false]);
    $app(['is_active' => false, 'is_online' => false, 'beacon_online' => false]); // retired: not counted

    $shop->cronJobs()->create(['name' => 'backup', 'status' => 'failed', 'last_reported_at' => now()]);
    $shop->cronJobs()->create(['name' => 'sitemap', 'status' => 'success', 'overdue' => true, 'last_reported_at' => now()]);
    $blog->cronJobs()->create(['name' => 'backup', 'status' => 'success', 'last_reported_at' => now()]);

    Alert::create(['system_id' => $shop->id, 'alert_type' => 'Critical', 'message' => 'now']);
    $old = Alert::create(['system_id' => $blog->id, 'alert_type' => 'Critical', 'message' => 'two days ago']);
    $old->forceFill(['created_at' => now()->subDays(2)])->save();

    $this->actingAs($this->viewer)->get(route('servers.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('servers.0.up_count', 1)
            ->where('servers.0.down_count', 1)
            ->where('servers.0.beacon_silent_count', 1)
            ->where('servers.0.cron_problem_count', 2)
            ->where('servers.0.alerts_24h_count', 1));
});
