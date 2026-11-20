<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use App\Models\User;
use App\Services\MonitoredSystemServices\UrlMonitorService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    Queue::fake();
    Http::fake(['93.184.216.*' => Http::response('', 200)]);
});

function probedSystem(array $attributes): MonitoredSystem
{
    return MonitoredSystem::factory()->create($attributes + [
        'type' => 'Website',
        'is_active' => true,
        'http_online' => true,
        'is_online' => true,
        'status' => 'Up',
    ]);
}

it('probes every active system with HTTP checks on, BeaconX or not, whatever the old cron flag says', function () {
    $hybrid = probedSystem(['url' => 'https://93.184.216.34', 'http_checks_enabled' => true, 'enable_beaconx_monitoring' => true, 'enable_cron_monitoring' => false]);
    $httpOnly = probedSystem(['url' => 'https://93.184.216.35', 'http_checks_enabled' => true, 'enable_beaconx_monitoring' => false, 'enable_cron_monitoring' => true]);
    $httpOff = probedSystem(['url' => 'https://93.184.216.36', 'http_checks_enabled' => false, 'enable_beaconx_monitoring' => true, 'enable_cron_monitoring' => true]);

    $probed = collect(app(UrlMonitorService::class)->monitorAllSites())->pluck('url');

    expect($probed)->toContain($hybrid->url, $httpOnly->url)
        ->not->toContain($httpOff->url);
});

it('toggles HTTP checks and BeaconX independently', function () {
    $this->seed(RolePermissionSeeder::class);
    $admin = tap(User::factory()->create())->assignRole('admin');
    $system = probedSystem(['url' => 'https://93.184.216.34', 'http_checks_enabled' => false, 'enable_beaconx_monitoring' => true]);

    $this->actingAs($admin)->patch(route('monitored-sites.toggle-http-checks', $system));
    expect($system->fresh())->http_checks_enabled->toBeTrue()->enable_beaconx_monitoring->toBeTrue();

    $this->actingAs($admin)->patch(route('monitored-sites.toggle-beaconx-monitoring', $system));
    expect($system->fresh())->http_checks_enabled->toBeTrue()->enable_beaconx_monitoring->toBeFalse();
});

it('keeps unprobed HTTP-only systems unprobed when folding the cron flag in', function () {
    $cronOffHttpOnly = probedSystem(['http_checks_enabled' => true, 'enable_cron_monitoring' => false, 'enable_beaconx_monitoring' => false]);
    $cronOffHybrid = probedSystem(['http_checks_enabled' => true, 'enable_cron_monitoring' => false, 'enable_beaconx_monitoring' => true]);
    $probed = probedSystem(['http_checks_enabled' => true, 'enable_cron_monitoring' => true, 'enable_beaconx_monitoring' => false]);

    $migration = require database_path('migrations/2026_11_20_000007_fold_cron_monitoring_into_http_checks.php');
    $migration->up();

    expect($cronOffHttpOnly->fresh()->http_checks_enabled)->toBeFalse()
        ->and($cronOffHybrid->fresh()->http_checks_enabled)->toBeTrue()
        ->and($probed->fresh()->http_checks_enabled)->toBeTrue();
});
