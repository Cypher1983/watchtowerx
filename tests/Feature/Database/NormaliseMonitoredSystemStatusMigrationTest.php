<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('makes status agree with is_online', function () {
    $staleUp = MonitoredSystem::factory()->create(['status' => 'Up', 'is_online' => false, 'is_active' => false]);
    $staleDown = MonitoredSystem::factory()->create(['status' => 'Down', 'is_online' => true]);
    $consistent = MonitoredSystem::factory()->create(['status' => 'Down', 'is_online' => false]);

    (require database_path('migrations/2026_11_18_000011_normalise_monitored_system_status_with_is_online.php'))->up();

    expect($staleUp->fresh()->status)->toBe('Down')
        ->and($staleDown->fresh()->status)->toBe('Up')
        ->and($consistent->fresh()->status)->toBe('Down');
});
