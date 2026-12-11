<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use App\Services\MonitoredSystemServices\MaintenanceWindowService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

beforeEach(function () {
    Carbon::setTestNow('2026-12-11 10:00:00');
    $this->service = app(MaintenanceWindowService::class);
    $this->site = MonitoredSystem::factory()->create([
        'maintenance_starts_at' => null,
        'maintenance_ends_at' => null,
        'maintenance_suppress_alerts' => false,
        'maintenance_suppress_status_flips' => false,
    ]);
});

it('opens a window from now that mutes alerts', function () {
    $this->service->start($this->site, 15, false);

    expect($this->site->fresh())
        ->maintenance_starts_at->toDateTimeString()->toBe('2026-12-11 10:00:00')
        ->maintenance_ends_at->toDateTimeString()->toBe('2026-12-11 10:15:00')
        ->maintenance_suppress_alerts->toBeTrue()
        ->maintenance_suppress_status_flips->toBeFalse()
        ->isInMaintenance()->toBeTrue();
});

it('replaces a window that is over', function () {
    $this->site->update(['maintenance_starts_at' => '2026-12-10 08:00:00', 'maintenance_ends_at' => '2026-12-10 09:00:00']);

    $this->service->start($this->site, 10, true);

    expect($this->site->fresh())
        ->maintenance_starts_at->toDateTimeString()->toBe('2026-12-11 10:00:00')
        ->maintenance_ends_at->toDateTimeString()->toBe('2026-12-11 10:10:00')
        ->maintenance_suppress_status_flips->toBeTrue();
});

it('never shortens or weakens a running window', function () {
    $this->site->update([
        'maintenance_starts_at' => '2026-12-11 09:00:00',
        'maintenance_ends_at' => '2026-12-11 12:00:00',
        'maintenance_suppress_status_flips' => true,
    ]);

    $this->service->start($this->site, 15, false);

    expect($this->site->fresh())
        ->maintenance_starts_at->toDateTimeString()->toBe('2026-12-11 09:00:00')
        ->maintenance_ends_at->toDateTimeString()->toBe('2026-12-11 12:00:00')
        ->maintenance_suppress_alerts->toBeTrue()
        ->maintenance_suppress_status_flips->toBeTrue();
});

it('extends a running window that would end sooner', function () {
    $this->site->update(['maintenance_starts_at' => '2026-12-11 09:50:00', 'maintenance_ends_at' => '2026-12-11 10:05:00']);

    $this->service->start($this->site, 30, false);

    expect($this->site->fresh())
        ->maintenance_starts_at->toDateTimeString()->toBe('2026-12-11 09:50:00')
        ->maintenance_ends_at->toDateTimeString()->toBe('2026-12-11 10:30:00');
});

it('ends a running window now', function () {
    $this->service->start($this->site, 15, false);
    Carbon::setTestNow('2026-12-11 10:04:00');

    $this->service->end($this->site);
    Carbon::setTestNow('2026-12-11 10:04:01');

    expect($this->site->fresh())
        ->maintenance_ends_at->toDateTimeString()->toBe('2026-12-11 10:04:00')
        ->isInMaintenance()->toBeFalse();
});

it('leaves a window scheduled for later alone', function () {
    $this->site->update(['maintenance_starts_at' => '2026-12-12 02:00:00', 'maintenance_ends_at' => '2026-12-12 04:00:00']);

    $this->service->end($this->site);

    expect($this->site->fresh()->maintenance_ends_at->toDateTimeString())->toBe('2026-12-12 04:00:00');
});
