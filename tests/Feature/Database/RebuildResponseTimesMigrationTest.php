<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemStatusLog;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function rebuildResponseTimes(): void
{
    $migration = require database_path('migrations/2026_11_20_000006_rebuild_response_times_from_http_checks.php');
    $migration->up();
}

it('rebuilds response_times from HTTP checks, newest first, for beacon systems', function () {
    $hybrid = MonitoredSystem::factory()->create([
        'enable_beaconx_monitoring' => true, 'http_checks_enabled' => true, 'response_times' => [0, 0, 250],
    ]);
    MonitoredSystemStatusLog::factory()->for($hybrid)->create(['checked_at' => now()->subMinutes(10), 'response_time' => 120]);
    MonitoredSystemStatusLog::factory()->for($hybrid)->create(['checked_at' => now()->subMinutes(5), 'response_time' => 130]);
    MonitoredSystemStatusLog::factory()->for($hybrid)->beacon()->create(['checked_at' => now()]);
    MonitoredSystemStatusLog::factory()->for($hybrid)->down()->create(['checked_at' => now()->subMinute()]);

    rebuildResponseTimes();
    rebuildResponseTimes();

    expect($hybrid->fresh()->response_times)->toBe([130, 120]);
});

it('clears response_times for beacon-only systems, even with HTTP checks from before the switch', function () {
    $beaconOnly = MonitoredSystem::factory()->create([
        'enable_beaconx_monitoring' => true, 'http_checks_enabled' => false, 'response_times' => [0, 0, 0],
    ]);
    MonitoredSystemStatusLog::factory()->for($beaconOnly)->create(['checked_at' => now()->subMonths(3), 'response_time' => 90]);

    rebuildResponseTimes();

    expect($beaconOnly->fresh()->response_times)->toBeNull();
});

it('leaves HTTP-only systems untouched', function () {
    $httpOnly = MonitoredSystem::factory()->create([
        'enable_beaconx_monitoring' => false, 'last_beacon_at' => null, 'response_times' => [410.5, 388.25],
    ]);

    rebuildResponseTimes();

    expect($httpOnly->fresh()->response_times)->toBe([410.5, 388.25]);
});
