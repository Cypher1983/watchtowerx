<?php

declare(strict_types=1);

use App\Models\HealthLog;
use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemBeaconError;
use App\Models\MonitoredSystemDailyStat;
use App\Models\MonitoredSystemStatusLog;
use App\Services\MonitoredSystemServices\StatsRollupService;
use App\Services\MonitoredSystemServices\UptimeEngine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-11-15 12:00:00'));
    $this->system = MonitoredSystem::factory()->create();
    $this->rollups = app(StatsRollupService::class);

    // Hourly HTTP checks from Nov 10 to now, down 02:00-05:00 on Nov 12, slow on Nov 11.
    for ($at = Carbon::parse('2026-11-10 00:00:00'); $at->lessThan(now()); $at->addHour()) {
        MonitoredSystemStatusLog::factory()->create([
            'monitored_system_id' => $this->system->id,
            'checked_at' => $at->copy(),
            'status' => $at->between('2026-11-12 02:00:00', '2026-11-12 04:59:59') ? 'Down' : 'Up',
            'response_time' => $at->isSameDay(Carbon::parse('2026-11-11')) ? 400 : 100,
            'source' => 'http',
        ]);
    }
    HealthLog::factory()->count(3)->create(['monitored_system_id' => $this->system->id, 'created_at' => '2026-11-12 08:00:00']);
    MonitoredSystemBeaconError::factory()->silence(3)->create([
        'monitored_system_id' => $this->system->id,
        'occurred_at' => '2026-11-12 10:00:00',
        'resolved_at' => '2026-11-12 11:00:00',
    ]);
    MonitoredSystemBeaconError::factory()->silence(1)->create([
        'monitored_system_id' => $this->system->id,
        'occurred_at' => '2026-11-12 14:00:00',
        'resolved_at' => '2026-11-12 14:01:00',
    ]);
});

it('rolls up a finished day from the raw history', function () {
    $row = $this->rollups->rollupDay($this->system, Carbon::parse('2026-11-12'));

    expect($row->only([
        'observed_seconds', 'down_seconds', 'http_down_seconds', 'beacon_down_seconds',
        'http_checks', 'http_failed_checks', 'beacons', 'confirmed_silences', 'silences', 'max_response_time_ms',
    ]))->toBe([
        'observed_seconds' => 86400,
        'down_seconds' => 4 * 3600,
        'http_down_seconds' => 3 * 3600,
        'beacon_down_seconds' => 3600,
        'http_checks' => 24,
        'http_failed_checks' => 3,
        'beacons' => 3,
        'confirmed_silences' => 1,
        'silences' => 2,
        'max_response_time_ms' => 100,
    ])->and($row->avg_response_time_ms)->toBe('100.00');
});

it('averages response time over successful checks', function () {
    expect($this->rollups->rollupDay($this->system, Carbon::parse('2026-11-11'))->avg_response_time_ms)->toBe('400.00');
});

it('recomputes a day in place when rolled up again', function () {
    $this->rollups->rollupDay($this->system, Carbon::parse('2026-11-12'));
    MonitoredSystemStatusLog::where('checked_at', '2026-11-12 06:00:00')->update(['status' => 'Down']);

    $row = $this->rollups->rollupDay($this->system, Carbon::parse('2026-11-12'));

    expect(MonitoredSystemDailyStat::count())->toBe(1)
        ->and($row->http_failed_checks)->toBe(4);
});

it('refuses to roll up a day that has not finished', function () {
    $this->rollups->rollupDay($this->system, Carbon::parse('2026-11-15'));
})->throws(InvalidArgumentException::class);

it('measures a range the same with or without rollups', function () {
    $from = Carbon::parse('2026-11-10 18:30:00');
    $raw = app(UptimeEngine::class)->measure($this->system, $from, now());

    expect($this->rollups->measureRange($this->system, $from, now()))->toEqual($raw);

    // Some days rolled up, one left as a gap.
    $this->rollups->rollupDay($this->system, Carbon::parse('2026-11-11'));
    $this->rollups->rollupDay($this->system, Carbon::parse('2026-11-13'));

    expect($this->rollups->measureRange($this->system, $from, now()))->toEqual($raw);
});

it('reads stored days instead of the raw history', function () {
    $this->rollups->rollupDay($this->system, Carbon::parse('2026-11-12'))->update(['down_seconds' => 0]);

    $range = $this->rollups->measureRange($this->system, Carbon::parse('2026-11-12'), Carbon::parse('2026-11-13'));

    expect($range->downSeconds)->toBe(0);
});

it('measures each day separately, with today up to now', function () {
    $days = $this->rollups->measureDays($this->system, Carbon::parse('2026-11-12'), now());

    expect(array_keys($days))->toBe(['2026-11-12', '2026-11-13', '2026-11-14', '2026-11-15'])
        ->and($days['2026-11-12']->downSeconds)->toBe(4 * 3600)
        ->and($days['2026-11-15']->observedSeconds)->toBe(12 * 3600);
});
