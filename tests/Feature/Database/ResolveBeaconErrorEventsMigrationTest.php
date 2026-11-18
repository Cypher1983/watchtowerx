<?php

declare(strict_types=1);

use App\Models\MonitoredSystemBeaconError;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('resolves event rows at the moment they occurred and leaves open silences alone', function () {
    $event = MonitoredSystemBeaconError::factory()->validationFailure()->create([
        'type' => 'ingestion_failure',
        'occurred_at' => '2026-08-25 02:42:48',
    ]);
    $silence = MonitoredSystemBeaconError::factory()->silence()->create();

    (require database_path('migrations/2026_11_18_000010_resolve_beacon_error_event_rows.php'))->up();

    expect($event->fresh()->resolved_at->toDateTimeString())->toBe('2026-08-25 02:42:48')
        ->and($silence->fresh()->resolved_at)->toBeNull();
});
