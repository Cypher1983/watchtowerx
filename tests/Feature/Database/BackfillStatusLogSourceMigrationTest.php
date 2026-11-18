<?php

declare(strict_types=1);

use App\Models\HealthLog;
use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemStatusLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

function runBackfillStatusLogSourceMigration(): void
{
    (require database_path('migrations/2026_11_18_000009_backfill_status_log_source_where_certain.php'))->up();
}

function statusLogAt(MonitoredSystem $system, string $at, ?string $source = null): MonitoredSystemStatusLog
{
    return MonitoredSystemStatusLog::factory()->create([
        'monitored_system_id' => $system->id,
        'checked_at' => Carbon::parse($at),
        'source' => $source,
    ]);
}

beforeEach(function () {
    // The HTTP path started writing source = 'http' at this moment.
    statusLogAt(MonitoredSystem::factory()->create(), '2026-07-22 08:20:00', 'http');
});

it('labels every NULL row of a system that never sent a beacon as http', function () {
    $system = MonitoredSystem::factory()->create();
    $early = statusLogAt($system, '2026-05-01 10:00:00');
    $late = statusLogAt($system, '2026-08-01 10:00:00');

    runBackfillStatusLogSourceMigration();

    expect($early->fresh()->source)->toBe('http')
        ->and($late->fresh()->source)->toBe('http');
});

it('labels only provable rows for a system that has beacons', function () {
    $system = MonitoredSystem::factory()->create();
    HealthLog::factory()->create(['monitored_system_id' => $system->id, 'created_at' => '2026-06-01 00:00:00']);

    $beforeFirstBeacon = statusLogAt($system, '2026-05-15 10:00:00');
    $ambiguous = statusLogAt($system, '2026-07-01 10:00:00');
    $afterHttpSource = statusLogAt($system, '2026-08-01 10:00:00');

    runBackfillStatusLogSourceMigration();

    expect($beforeFirstBeacon->fresh()->source)->toBe('http')
        ->and($ambiguous->fresh()->source)->toBeNull()
        ->and($afterHttpSource->fresh()->source)->toBe('beacon');
});

it('never changes rows that already have a source', function () {
    $system = MonitoredSystem::factory()->create();
    HealthLog::factory()->create(['monitored_system_id' => $system->id, 'created_at' => '2026-06-01 00:00:00']);
    $explicit = statusLogAt($system, '2026-08-01 10:00:00', 'http');

    runBackfillStatusLogSourceMigration();

    expect($explicit->fresh()->source)->toBe('http');
});
