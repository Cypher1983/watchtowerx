<?php

declare(strict_types=1);

use App\Models\HealthLog;
use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemBeaconError;
use App\Services\MonitoredSystemServices\UptimeCalculatorService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    // A hybrid system (HTTP checks on) with beacon history, so silences feed uptime.
    $this->system = MonitoredSystem::factory()->create([
        'enable_beaconx_monitoring' => true,
        'http_checks_enabled' => true,
        'enable_cron_monitoring' => true,
    ]);
    HealthLog::factory()->create(['monitored_system_id' => $this->system->id, 'created_at' => now()->subDays(20)]);
});

function uptimeOf(MonitoredSystem $system): ?float
{
    return app(UptimeCalculatorService::class)->calculate($system);
}

it('counts a confirmed silence as downtime', function () {
    MonitoredSystemBeaconError::factory()->silence(MonitoredSystemBeaconError::CONFIRMED_AFTER_MISSES)->create([
        'monitored_system_id' => $this->system->id,
        'occurred_at' => now()->subDays(2),
        'resolved_at' => now()->subDays(2)->addHours(12),
    ]);

    // 12 hours down out of 30 days.
    expect(uptimeOf($this->system))->toBe(round((1 - (12 * 3600) / (30 * 86400)) * 100, 2));
});

it('ignores an unconfirmed late beacon', function () {
    MonitoredSystemBeaconError::factory()->silence(1)->create([
        'monitored_system_id' => $this->system->id,
        'occurred_at' => now()->subDays(2),
        'resolved_at' => now()->subDays(2)->addSeconds(40),
    ]);

    expect(uptimeOf($this->system))->toBe(100.0);
});

function beaconOnlySystem(): MonitoredSystem
{
    return MonitoredSystem::factory()->create([
        'enable_beaconx_monitoring' => true,
        'http_checks_enabled' => false,
        'enable_cron_monitoring' => false,
    ]);
}

it('computes uptime for a beacon-only system from confirmed silences since its first beacon', function () {
    $system = beaconOnlySystem();
    $this->freezeTime();
    HealthLog::factory()->create(['monitored_system_id' => $system->id, 'created_at' => now()->subDays(10)]);
    MonitoredSystemBeaconError::factory()->silence(5)->create([
        'monitored_system_id' => $system->id,
        'occurred_at' => now()->subDays(3),
        'resolved_at' => now()->subDays(3)->addHours(12),
    ]);

    // 12 hours down out of the 10 days since the agent first reported.
    expect(uptimeOf($system))->toBe(round((1 - (12 * 3600) / (10 * 86400)) * 100, 2));
});

it('has no uptime for a beacon-only system whose agent never reported or reported under a day ago', function () {
    $never = beaconOnlySystem();
    $fresh = beaconOnlySystem();
    HealthLog::factory()->create(['monitored_system_id' => $fresh->id, 'created_at' => now()->subHours(3)]);

    expect(uptimeOf($never))->toBeNull()
        ->and(uptimeOf($fresh))->toBeNull();
});
