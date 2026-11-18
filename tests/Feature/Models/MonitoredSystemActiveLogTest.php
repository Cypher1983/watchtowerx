<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemActiveLog;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('links active logs to their monitored system via system_id', function () {
    $system = MonitoredSystem::factory()->create();

    $system->logActiveStateChange(false);

    $log = MonitoredSystemActiveLog::first();

    expect($log->system_id)->toBe($system->id)
        ->and($system->activeLogs()->count())->toBe(1)
        ->and($log->monitoredSystem->is($system))->toBeTrue()
        ->and(MonitoredSystemActiveLog::forSystem($system->id)->count())->toBe(1);
});
