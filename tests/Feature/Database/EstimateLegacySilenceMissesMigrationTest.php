<?php

declare(strict_types=1);

use App\Models\MonitoredSystemBeaconError;
use App\Models\ScheduledTask;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function runEstimateLegacySilencesMigration(): void
{
    (require database_path('migrations/2026_11_18_000012_estimate_missed_checks_on_legacy_silences.php'))->up();
}

beforeEach(function () {
    ScheduledTask::create([
        'task_name' => 'Check Heartbeats',
        'command' => 'app:check-heartbeats',
        'cron_expression' => '*/2 * * * *',
        'is_enabled' => true,
    ]);
});

it('estimates misses from duration so sub-cycle flickers stay unconfirmed and outages confirm', function () {
    $flicker = MonitoredSystemBeaconError::factory()->silence(1)->create([
        'occurred_at' => '2026-08-20 10:00:00', 'resolved_at' => '2026-08-20 10:00:05',
    ]);
    $outage = MonitoredSystemBeaconError::factory()->silence(1)->create([
        'occurred_at' => '2026-08-20 10:00:00', 'resolved_at' => '2026-08-20 10:30:00',
    ]);
    $open = MonitoredSystemBeaconError::factory()->silence(1)->create([
        'occurred_at' => now()->subHours(2), 'resolved_at' => null,
    ]);

    runEstimateLegacySilencesMigration();

    expect($flicker->fresh()->consecutive_failures)->toBe(1)
        ->and($flicker->fresh()->isConfirmedSilence())->toBeFalse()
        ->and($outage->fresh()->consecutive_failures)->toBe(16)
        ->and($open->fresh()->isConfirmedSilence())->toBeTrue();
});

it('leaves rows that were already counted and non-silence rows alone', function () {
    $counted = MonitoredSystemBeaconError::factory()->silence(3)->create([
        'occurred_at' => '2026-08-20 10:00:00', 'resolved_at' => '2026-08-20 12:00:00',
    ]);
    $event = MonitoredSystemBeaconError::factory()->validationFailure()->create([
        'occurred_at' => '2026-08-20 10:00:00', 'resolved_at' => '2026-08-20 10:00:00',
    ]);

    runEstimateLegacySilencesMigration();

    expect($counted->fresh()->consecutive_failures)->toBe(3)
        ->and($event->fresh()->consecutive_failures)->toBeNull();
});
