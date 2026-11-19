<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemStatusLog;
use App\Services\MonitoredSystemServices\DashboardAnalyticsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-11-15 12:00:00'));
    $this->analytics = app(DashboardAnalyticsService::class);
});

/** Hourly HTTP checks over [from, to), Down at the given hours (Y-m-d H:00). */
function hourlyChecks(MonitoredSystem $system, string $from, string $to, array $downHours = []): void
{
    for ($at = Carbon::parse($from); $at->lessThan(Carbon::parse($to)); $at->addHour()) {
        MonitoredSystemStatusLog::factory()->create([
            'monitored_system_id' => $system->id,
            'checked_at' => $at->copy(),
            'status' => in_array($at->format('Y-m-d H:00'), $downHours, true) ? 'Down' : 'Up',
            'source' => 'http',
        ]);
    }
}

it('averages uptime across systems by observed time', function () {
    $busy = MonitoredSystem::factory()->create(['is_active' => true]);
    $brief = MonitoredSystem::factory()->create(['is_active' => true]);
    hourlyChecks($busy, '2026-11-13 00:00', '2026-11-15 00:00');                      // 48h observed, all up
    hourlyChecks($brief, '2026-11-14 22:00', '2026-11-15 00:00', ['2026-11-14 22:00']); // 2h observed, 1h down

    $average = $this->analytics->calculateAverageUptimeForDateRange(Carbon::parse('2026-11-13'), Carbon::parse('2026-11-14')->endOfDay());

    // 1h down over 50h observed, not the 75% a plain mean of 100% and 50% would give.
    expect($average)->toBe(round((1 - 1 / 50) * 100, 2));
});

it('ignores inactive systems and reports null when nothing was observed', function () {
    $inactive = MonitoredSystem::factory()->create(['is_active' => false]);
    hourlyChecks($inactive, '2026-11-13 00:00', '2026-11-14 00:00', ['2026-11-13 05:00']);

    expect($this->analytics->calculateAverageUptimeForDateRange(Carbon::parse('2026-11-13'), Carbon::parse('2026-11-13')->endOfDay()))->toBeNull()
        ->and($this->analytics->calculateCurrentUptime())->toBeNull();
});

it('gives the current uptime for today so far', function () {
    $system = MonitoredSystem::factory()->create(['is_active' => true]);
    hourlyChecks($system, '2026-11-15 00:00', '2026-11-15 12:00', ['2026-11-15 03:00', '2026-11-15 04:00', '2026-11-15 05:00']);

    expect($this->analytics->calculateCurrentUptime())->toBe(75.0)
        ->and($this->analytics->calculateSiteCurrentUptime($system->id))->toBe(75.0);
});

it('charts one point per day with gaps where nothing was observed', function () {
    $system = MonitoredSystem::factory()->create(['is_active' => true]);
    hourlyChecks($system, '2026-11-12 00:00', '2026-11-13 00:00', ['2026-11-12 06:00', '2026-11-12 07:00', '2026-11-12 08:00']);
    hourlyChecks($system, '2026-11-14 00:00', '2026-11-15 12:00');

    $chart = $this->analytics->getUptimeChartData(Carbon::parse('2026-11-11'), Carbon::parse('2026-11-15')->endOfDay());
    $siteChart = $this->analytics->getSiteUptimeChartData($system->id, Carbon::parse('2026-11-11'), Carbon::parse('2026-11-15')->endOfDay());

    expect($chart['labels'])->toBe(['Nov 11', 'Nov 12', 'Nov 13', 'Nov 14', 'Nov 15'])
        ->and($chart['datasets'][0]['data'])->toBe([null, 87.5, null, 100.0, 100.0])
        ->and($chart['minUptime'])->toBe(85.5)
        ->and($siteChart['datasets'][0]['data'])->toBe($chart['datasets'][0]['data']);
});

it('gives the same chart from daily rollups as from raw history', function () {
    $system = MonitoredSystem::factory()->create(['is_active' => true]);
    hourlyChecks($system, '2026-11-10 00:00', '2026-11-15 12:00', ['2026-11-11 01:00', '2026-11-13 20:00']);
    $raw = $this->analytics->getSiteUptimeChartData($system->id, Carbon::parse('2026-11-10'), now());

    $this->artisan('stats:rollup', ['--from' => '2026-11-10'])->assertSuccessful();

    expect($this->analytics->getSiteUptimeChartData($system->id, Carbon::parse('2026-11-10'), now()))->toBe($raw);
});
