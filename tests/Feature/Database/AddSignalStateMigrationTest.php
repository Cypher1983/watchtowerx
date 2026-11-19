<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemBeaconError;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Schema;

// The test re-runs a schema migration (DDL commits implicitly in MySQL).
uses(DatabaseTruncation::class);

function rerunSignalStateMigration(): void
{
    $migration = require database_path('migrations/2026_11_18_000013_add_http_online_and_beacon_online_to_monitored_systems.php');
    $migration->down();
    $migration->up();
}

it('backfills each signal from the current state', function () {
    $httpUp = MonitoredSystem::factory()->create(['enable_cron_monitoring' => true, 'http_checks_enabled' => true, 'enable_beaconx_monitoring' => false, 'is_online' => true]);
    $httpDown = MonitoredSystem::factory()->create(['enable_cron_monitoring' => true, 'http_checks_enabled' => true, 'enable_beaconx_monitoring' => false, 'is_online' => false]);
    $beaconPending = MonitoredSystem::factory()->create(['enable_cron_monitoring' => false, 'http_checks_enabled' => false, 'enable_beaconx_monitoring' => true, 'last_beacon_at' => null]);
    $beaconUp = MonitoredSystem::factory()->create(['enable_cron_monitoring' => false, 'http_checks_enabled' => false, 'enable_beaconx_monitoring' => true, 'last_beacon_at' => now()]);
    $beaconSilent = MonitoredSystem::factory()->create(['enable_cron_monitoring' => false, 'http_checks_enabled' => true, 'enable_beaconx_monitoring' => true, 'last_beacon_at' => now()->subDays(60)]);
    MonitoredSystemBeaconError::factory()->silence(500)->create(['monitored_system_id' => $beaconSilent->id]);

    rerunSignalStateMigration();

    expect(Schema::hasColumns('monitored_systems', ['http_online', 'beacon_online']))->toBeTrue()
        ->and($httpUp->fresh()->http_online)->toBeTrue()
        ->and($httpUp->fresh()->beacon_online)->toBeNull()
        ->and($httpDown->fresh()->http_online)->toBeFalse()
        ->and($beaconPending->fresh()->beacon_online)->toBeNull()
        ->and($beaconUp->fresh()->beacon_online)->toBeTrue()
        ->and($beaconSilent->fresh()->beacon_online)->toBeFalse()
        ->and($beaconSilent->fresh()->http_online)->toBeNull();
});
