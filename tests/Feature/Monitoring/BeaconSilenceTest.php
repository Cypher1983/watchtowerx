<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemBeaconError;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

const SILENCE_THRESHOLD_MINUTES = 5;

beforeEach(function () {
    Queue::fake();

    $this->server = MonitoredSystem::factory()->create([
        'is_active' => true,
        'is_online' => true,
        'status' => 'Up',
        'consecutive_failures' => 0,
        'enable_beaconx_monitoring' => true,
        'enable_cron_monitoring' => false,
        'http_checks_enabled' => false,
        'beacon_alerts_enabled' => true,
        'beacon_silence_threshold_minutes' => SILENCE_THRESHOLD_MINUTES,
        'last_beacon_at' => now(),
    ]);
});

/** Advance past the silence threshold, then run one heartbeat check cycle. */
function runSilentCycle(int $minutesLater = 2): void
{
    test()->travel($minutesLater)->minutes();
    test()->artisan('app:check-heartbeats')->assertSuccessful();
}

function openSilence(MonitoredSystem $server): ?MonitoredSystemBeaconError
{
    return MonitoredSystemBeaconError::where('monitored_system_id', $server->id)
        ->where('type', 'silence')
        ->whereNull('resolved_at')
        ->first();
}

it('keeps one open silence per outage and counts each missed check on it', function () {
    runSilentCycle(SILENCE_THRESHOLD_MINUTES + 1);
    runSilentCycle();
    runSilentCycle();

    expect(MonitoredSystemBeaconError::where('type', 'silence')->count())->toBe(1)
        ->and(openSilence($this->server)->consecutive_failures)->toBe(3);
});
