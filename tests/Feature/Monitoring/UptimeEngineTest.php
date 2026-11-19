<?php

declare(strict_types=1);

use App\Models\HealthLog;
use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemBeaconError;
use App\Models\MonitoredSystemStatusLog;
use App\Services\MonitoredSystemServices\UptimeEngine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->system = MonitoredSystem::factory()->create();
    $this->day = Carbon::parse('2026-11-10 00:00:00');
});

function httpCheck(MonitoredSystem $system, Carbon $at, string $status = 'Up', ?string $source = 'http'): void
{
    MonitoredSystemStatusLog::factory()->create([
        'monitored_system_id' => $system->id,
        'checked_at' => $at,
        'status' => $status,
        'source' => $source,
    ]);
}

/** HTTP checks every 5 minutes over [from, to), Down within [downFrom, downTo). */
function httpChecksEvery5Min(MonitoredSystem $system, Carbon $from, Carbon $to, ?Carbon $downFrom = null, ?Carbon $downTo = null): void
{
    for ($at = $from->copy(); $at->lessThan($to); $at->addMinutes(5)) {
        $down = $downFrom && $at->greaterThanOrEqualTo($downFrom) && $at->lessThan($downTo);
        httpCheck($system, $at->copy(), $down ? 'Down' : 'Up');
    }
}

function confirmedSilence(MonitoredSystem $system, Carbon $from, ?Carbon $to, int $misses = MonitoredSystemBeaconError::CONFIRMED_AFTER_MISSES): void
{
    MonitoredSystemBeaconError::factory()->silence($misses)->create([
        'monitored_system_id' => $system->id,
        'occurred_at' => $from,
        'resolved_at' => $to,
    ]);
}

function measure(MonitoredSystem $system, Carbon $from, Carbon $to)
{
    return app(UptimeEngine::class)->measure($system, $from, $to);
}

it('knows nothing about a system without checks or beacons', function () {
    $m = measure($this->system, $this->day, $this->day->copy()->addDay());

    expect($m->observedSeconds)->toBe(0)
        ->and($m->uptimePercent())->toBeNull();
});

it('measures HTTP downtime from the checks', function () {
    httpChecksEvery5Min($this->system, $this->day, $this->day->copy()->addDay(), $this->day->copy()->addHours(6), $this->day->copy()->addHours(8));

    $m = measure($this->system, $this->day, $this->day->copy()->addDay());

    expect($m->observedSeconds)->toBe(86400)
        ->and($m->downSeconds)->toBe(2 * 3600)
        ->and($m->httpDownSeconds)->toBe(2 * 3600)
        ->and($m->beaconDownSeconds)->toBe(0);
});

it('carries the state of the last check before the window into it', function () {
    httpCheck($this->system, $this->day->copy()->subMinutes(2), 'Down');
    httpCheck($this->system, $this->day->copy()->addMinutes(3), 'Up');

    $m = measure($this->system, $this->day, $this->day->copy()->addHour());

    expect($m->downSeconds)->toBe(180)
        ->and($m->observedSeconds)->toBe(3600);
});

it('stops trusting an HTTP state an hour after the last check', function () {
    httpCheck($this->system, $this->day, 'Down');

    $m = measure($this->system, $this->day, $this->day->copy()->addDay());

    expect($m->observedSeconds)->toBe(UptimeEngine::HTTP_STATE_VALID_FOR_MINUTES * 60)
        ->and($m->downSeconds)->toBe(UptimeEngine::HTTP_STATE_VALID_FOR_MINUTES * 60);
});

it('ignores status logs that did not come from HTTP checks', function () {
    httpCheck($this->system, $this->day, 'Down', 'beacon');
    httpCheck($this->system, $this->day->copy()->addMinute(), 'Down', null);

    expect(measure($this->system, $this->day, $this->day->copy()->addDay())->observedSeconds)->toBe(0);
});

it('observes the beacon from the first report on and counts confirmed silences', function () {
    HealthLog::factory()->create(['monitored_system_id' => $this->system->id, 'created_at' => $this->day->copy()->addHours(4)]);
    confirmedSilence($this->system, $this->day->copy()->addHours(10), $this->day->copy()->addHours(13));
    confirmedSilence($this->system, $this->day->copy()->addHours(15), $this->day->copy()->addHours(16), misses: 1);

    $m = measure($this->system, $this->day, $this->day->copy()->addDay());

    expect($m->observedSeconds)->toBe(20 * 3600)
        ->and($m->downSeconds)->toBe(3 * 3600)
        ->and($m->beaconDownSeconds)->toBe(3 * 3600);
});

it('counts an unresolved silence as down until the end of the window', function () {
    HealthLog::factory()->create(['monitored_system_id' => $this->system->id, 'created_at' => $this->day->copy()->subDays(3)]);
    confirmedSilence($this->system, $this->day->copy()->addHours(20), null);

    expect(measure($this->system, $this->day, $this->day->copy()->addDay())->downSeconds)->toBe(4 * 3600);
});

it('does not double-count overlapping HTTP and beacon outages', function () {
    HealthLog::factory()->create(['monitored_system_id' => $this->system->id, 'created_at' => $this->day->copy()->subDay()]);
    httpChecksEvery5Min($this->system, $this->day, $this->day->copy()->addDay(), $this->day->copy()->addHours(2), $this->day->copy()->addHours(5));
    confirmedSilence($this->system, $this->day->copy()->addHours(4), $this->day->copy()->addHours(6));

    $m = measure($this->system, $this->day, $this->day->copy()->addDay());

    expect($m->downSeconds)->toBe(4 * 3600)
        ->and($m->httpDownSeconds)->toBe(3 * 3600)
        ->and($m->beaconDownSeconds)->toBe(2 * 3600)
        ->and($m->uptimePercent())->toBe(round((1 - 4 / 24) * 100, 2));
});

it('adds up exactly across adjacent windows', function () {
    HealthLog::factory()->create(['monitored_system_id' => $this->system->id, 'created_at' => $this->day->copy()->addHours(3)]);
    httpChecksEvery5Min($this->system, $this->day->copy()->addHours(1), $this->day->copy()->addHours(40), $this->day->copy()->addHours(22), $this->day->copy()->addHours(27));
    confirmedSilence($this->system, $this->day->copy()->addHours(23), $this->day->copy()->addHours(30));

    $whole = measure($this->system, $this->day, $this->day->copy()->addDays(2));
    $split = measure($this->system, $this->day, $this->day->copy()->addDay())
        ->plus(measure($this->system, $this->day->copy()->addDay(), $this->day->copy()->addDays(2)));

    expect($split)->toEqual($whole);
});
