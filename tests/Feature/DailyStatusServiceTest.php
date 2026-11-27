<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemDailyStat;
use App\Services\MonitoredSystemServices\DailyStatusService;
use App\Services\MonitoredSystemServices\UptimeMeasurement;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function storeDay(MonitoredSystem $system, string $date, int $observed, int $down): void
{
    MonitoredSystemDailyStat::create([
        'monitored_system_id' => $system->id,
        'date' => $date,
        'observed_seconds' => $observed,
        'down_seconds' => $down,
        'http_down_seconds' => $down,
        'beacon_down_seconds' => 0,
        'http_checks' => 0,
        'http_failed_checks' => 0,
        'beacons' => 0,
        'confirmed_silences' => 0,
        'silences' => 0,
    ]);
}

it('labels a day by how long the site was down', function (?UptimeMeasurement $measurement, string $state) {
    expect(app(DailyStatusService::class)->classify($measurement))->toBe($state);
})->with([
    'nothing measured' => [null, DailyStatusService::STATE_NONE],
    'no observed time' => [new UptimeMeasurement(0, 0), DailyStatusService::STATE_NONE],
    'up all day' => [new UptimeMeasurement(86400, 0), DailyStatusService::STATE_UP],
    'short outage' => [new UptimeMeasurement(86400, 600), DailyStatusService::STATE_PARTIAL],
    'just under an hour' => [new UptimeMeasurement(86400, DailyStatusService::DOWN_DAY_SECONDS - 1), DailyStatusService::STATE_PARTIAL],
    'an hour or more' => [new UptimeMeasurement(86400, DailyStatusService::DOWN_DAY_SECONDS), DailyStatusService::STATE_DOWN],
]);

it('gives one entry per day, from stored stats, with gaps as no data', function () {
    $this->travelTo(Carbon::parse('2026-11-27 10:00:00'));
    $site = MonitoredSystem::factory()->create();
    storeDay($site, '2026-11-24', 86400, 0);
    storeDay($site, '2026-11-26', 86400, 7200);

    $days = app(DailyStatusService::class)->forSystems(
        collect([$site]),
        Carbon::parse('2026-11-24'),
        Carbon::parse('2026-11-27'),
    )[$site->id];

    expect(array_column($days, 'date'))->toBe(['2026-11-24', '2026-11-25', '2026-11-26', '2026-11-27'])
        ->and(array_column($days, 'state'))->toBe(['up', 'none', 'down', 'none'])
        ->and($days[2]['uptime'])->toBe(round((86400 - 7200) / 86400 * 100, 2));
});

it('keeps each site to its own stats', function () {
    $this->travelTo(Carbon::parse('2026-11-27 10:00:00'));
    [$a, $b] = MonitoredSystem::factory()->count(2)->create()->all();
    storeDay($a, '2026-11-26', 86400, 0);
    storeDay($b, '2026-11-26', 86400, 300);

    $result = app(DailyStatusService::class)->forSystems(collect([$a, $b]), Carbon::parse('2026-11-26'), Carbon::parse('2026-11-26'));

    expect($result[$a->id][0]['state'])->toBe('up')
        ->and($result[$b->id][0]['state'])->toBe('partial');
});
