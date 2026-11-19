<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemDailyStat;
use App\Models\MonitoredSystemStatusLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-11-15 09:00:00'));
    $this->system = MonitoredSystem::factory()->create();
});

function rolledUpDays(): array
{
    return MonitoredSystemDailyStat::orderBy('date')->get()
        ->map(fn (MonitoredSystemDailyStat $row) => $row->monitored_system_id.'@'.$row->date->toDateString())
        ->all();
}

it('re-rolls the last two finished days by default', function () {
    $this->artisan('stats:rollup')->assertSuccessful();

    expect(rolledUpDays())->toBe([
        $this->system->id.'@2026-11-13',
        $this->system->id.'@2026-11-14',
    ]);
});

it('rolls up a chosen range for one system', function () {
    $other = MonitoredSystem::factory()->create();

    $this->artisan('stats:rollup', ['--from' => '2026-11-01', '--to' => '2026-11-03', '--system' => $other->id])
        ->assertSuccessful();

    expect(rolledUpDays())->toBe([
        $other->id.'@2026-11-01',
        $other->id.'@2026-11-02',
        $other->id.'@2026-11-03',
    ]);
});

it('stores the day measured from raw history', function () {
    MonitoredSystemStatusLog::factory()->create([
        'monitored_system_id' => $this->system->id,
        'checked_at' => '2026-11-14 10:00:00',
        'status' => 'Down',
        'source' => 'http',
    ]);

    $this->artisan('stats:rollup')->assertSuccessful();

    $row = MonitoredSystemDailyStat::whereDate('date', '2026-11-14')->sole();
    expect($row->down_seconds)->toBe(3600)
        ->and($row->http_failed_checks)->toBe(1);
});

it('is idempotent', function () {
    $this->artisan('stats:rollup')->assertSuccessful();
    $this->artisan('stats:rollup')->assertSuccessful();

    expect(MonitoredSystemDailyStat::count())->toBe(2);
});

it('refuses unfinished or inverted ranges and bad dates', function (array $options) {
    $this->artisan('stats:rollup', $options)->assertFailed();

    expect(MonitoredSystemDailyStat::count())->toBe(0);
})->with([
    'today' => [['--to' => '2026-11-15']],
    'from after to' => [['--from' => '2026-11-10', '--to' => '2026-11-05']],
    'not a date' => [['--from' => 'last tuesday-ish']],
]);
