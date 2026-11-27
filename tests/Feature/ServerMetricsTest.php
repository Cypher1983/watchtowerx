<?php

declare(strict_types=1);

use App\Models\HealthLog;
use App\Models\MonitoredSystem;
use App\Models\Server;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->admin = tap(User::factory()->create())->assignRole('admin');
});

function reportFor(MonitoredSystem $site, int $minutesAgo, array $usage): void
{
    HealthLog::factory()->create(['monitored_system_id' => $site->id, ...$usage])
        ->forceFill(['created_at' => now()->subMinutes($minutesAgo)])->save();
}

it('shows each server the newest report from any of its sites', function () {
    $server = Server::factory()->create();
    $a = MonitoredSystem::factory()->create(['server_id' => $server->id, 'is_active' => true]);
    $b = MonitoredSystem::factory()->create(['server_id' => $server->id, 'is_active' => true]);
    reportFor($a, 5, ['cpu_usage' => 10, 'ram_usage' => 20, 'disk_usage' => 30]);
    reportFor($b, 1, ['cpu_usage' => 80, 'ram_usage' => 70, 'disk_usage' => 93]);

    $this->actingAs($this->admin)->get(route('servers.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('servers.0.latest_metrics.cpu', 80)
            ->where('servers.0.latest_metrics.disk', 93)
            ->where('servers.0.latest_metrics.stale', false)
            ->missing('servers.0.monitored_systems'));
});

it('sends no metrics for a server whose sites never reported', function () {
    $server = Server::factory()->create();
    MonitoredSystem::factory()->create(['server_id' => $server->id, 'is_active' => true]);

    $this->actingAs($this->admin)->get(route('servers.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('servers.0.latest_metrics', null));
});

it('marks a report older than the stale limit as stale', function () {
    $server = Server::factory()->create();
    $site = MonitoredSystem::factory()->create(['server_id' => $server->id, 'is_active' => true]);
    reportFor($site, Server::METRICS_STALE_AFTER_MINUTES + 15, ['cpu_usage' => 10, 'ram_usage' => 20, 'disk_usage' => 30]);

    $this->actingAs($this->admin)->get(route('servers.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('servers.0.latest_metrics.stale', true));
});
