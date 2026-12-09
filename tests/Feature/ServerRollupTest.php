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

it('shows on the server page every app\'s cron jobs, problems first, and the recent alerts', function () {
    $server = Server::factory()->create();
    $shop = MonitoredSystem::factory()->create(['server_id' => $server->id, 'is_active' => true, 'name' => 'Shop']);
    $blog = MonitoredSystem::factory()->create(['server_id' => $server->id, 'is_active' => true, 'name' => 'Blog']);
    $retired = MonitoredSystem::factory()->create(['server_id' => $server->id, 'is_active' => false, 'name' => 'Old']);
    $elsewhere = MonitoredSystem::factory()->create(['is_active' => true]);

    $shop->cronJobs()->create(['name' => 'backup', 'status' => 'success', 'last_reported_at' => now()]);
    $blog->cronJobs()->create(['name' => 'sitemap', 'status' => 'failed', 'exit_code' => 3, 'last_reported_at' => now()]);
    $retired->cronJobs()->create(['name' => 'legacy', 'status' => 'failed', 'last_reported_at' => now()]);

    Alert::create(['system_id' => $shop->id, 'alert_type' => 'Warning', 'message' => 'Cron jobs: backup failed']);
    Alert::create(['system_id' => $elsewhere->id, 'alert_type' => 'Critical', 'message' => 'not this server']);

    $this->actingAs($this->viewer)->get(route('servers.show', $server))
        ->assertInertia(fn (Assert $page) => $page
            ->has('cronJobs', 2)
            ->where('cronJobs.0.name', 'sitemap')
            ->where('cronJobs.0.problem', 'failed')
            ->where('cronJobs.0.system.name', 'Blog')
            ->where('cronJobs.1.name', 'backup')
            ->has('recentAlerts', 1)
            ->where('recentAlerts.0.system.name', 'Shop')
            ->where('latestMetrics', null));
});
