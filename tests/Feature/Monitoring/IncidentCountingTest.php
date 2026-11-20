<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemBeaconError;
use App\Models\MonitoredSystemStatusLog;
use App\Services\MonitoredSystemServices\IncidentCountingService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    Carbon::setTestNow('2026-11-20 12:00:00');
    $this->system = MonitoredSystem::factory()->create();
    $this->service = app(IncidentCountingService::class);
});

afterEach(fn () => Carbon::setTestNow());

/** @param  array<int, array{string, string, string}>  $checks  [time, status, source] */
function statusLogs(MonitoredSystem $system, array $checks): void
{
    foreach ($checks as [$at, $status, $source]) {
        MonitoredSystemStatusLog::factory()->for($system)->create([
            'checked_at' => Carbon::parse($at),
            'status' => $status,
            'source' => $source,
        ]);
    }
}

function silence(MonitoredSystem $system, string $at, int $misses): void
{
    MonitoredSystemBeaconError::factory()->silence($misses)->resolved()->create([
        'monitored_system_id' => $system->id,
        'occurred_at' => Carbon::parse($at),
    ]);
}

it('counts confirmed beacon silences as beacon outages', function () {
    statusLogs($this->system, [
        ['2026-11-20 08:00', 'Up', 'http'],
        ['2026-11-20 08:05', 'Down', 'http'],
        ['2026-11-20 08:10', 'Up', 'http'],
    ]);
    silence($this->system, '2026-11-20 09:00', MonitoredSystemBeaconError::CONFIRMED_AFTER_MISSES);
    silence($this->system, '2026-11-20 10:00', 1); // a single late beacon is not an outage

    $counts = $this->service->countOutagesForSystemsBulk([$this->system->id], now()->subDay(), now());

    expect($counts[$this->system->id])->toBe(['total' => 2, 'http' => 1, 'beacon' => 1]);
});

it('ignores legacy beacon status logs so beacon outages are not counted twice', function () {
    statusLogs($this->system, [
        ['2026-11-20 08:00', 'Up', 'http'],
        ['2026-11-20 08:01', 'Down', 'beacon'],
        ['2026-11-20 08:05', 'Down', 'http'],
    ]);
    silence($this->system, '2026-11-20 08:01', 2);

    $counts = $this->service->countOutagesForSystemsBulk([$this->system->id], now()->subDay(), now());

    expect($counts[$this->system->id])->toBe(['total' => 2, 'http' => 1, 'beacon' => 1]);
});

it('includes confirmed silences in the per-day outage counts', function () {
    statusLogs($this->system, [
        ['2026-11-18 08:00', 'Up', 'http'],
        ['2026-11-18 08:05', 'Down', 'http'],
    ]);
    silence($this->system, '2026-11-19 03:00', 3);
    silence($this->system, '2026-11-19 05:00', 1);

    $perDay = $this->service->countOutagesPerDayForSystem($this->system->id, now()->subDays(3), now());

    expect($perDay)->toMatchArray(['Nov 18' => 1, 'Nov 19' => 1]);
});
