<?php

declare(strict_types=1);

use App\Models\HealthLog;
use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemHealthHour;
use App\Models\ScheduledTask;
use App\Services\MonitoredSystemServices\HealthHourRollupService;
use App\Services\MonitoredSystemServices\SiteResourceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

beforeEach(function () {
    Carbon::setTestNow('2026-12-18 12:30:00');
    $this->system = MonitoredSystem::factory()->create();
    $this->log = function (string $at, array $meta = [], float $cpu = 10.0, ?MonitoredSystem $system = null) {
        $log = HealthLog::create([
            'monitored_system_id' => ($system ?? $this->system)->id,
            'cpu_usage' => $cpu,
            'ram_usage' => 40,
            'disk_usage' => 60,
            'status' => 'healthy',
            'meta_data' => $meta,
        ]);
        $log->forceFill(['created_at' => $at, 'updated_at' => $at])->save();

        return $log;
    };
    $this->rollups = fn () => app(HealthHourRollupService::class);
});

it('summarises an hour of reports', function () {
    ($this->log)('2026-12-18 09:59:00', ['network' => ['rx' => 0, 'tx' => 0], 'uptime' => 1000]);
    ($this->log)('2026-12-18 10:00:00', ['network' => ['rx' => 600, 'tx' => 60], 'uptime' => 1060, 'pending_jobs' => 4, 'avg_response_time' => 100, 'database' => ['latency_ms' => 2, 'connections_used_pct' => 30]], 20);
    ($this->log)('2026-12-18 10:30:00', ['network' => ['rx' => 18_600, 'tx' => 1_860], 'uptime' => 2860, 'pending_jobs' => 9, 'avg_response_time' => 300, 'database' => ['latency_ms' => 4, 'connections_used_pct' => 55]], 60);
    ($this->log)('2026-12-18 11:00:00', [], 99); // the next hour

    $hour = ($this->rollups)()->rollupHour($this->system, Carbon::parse('2026-12-18 10:00:00'));

    expect($hour->only(['reports', 'pending_jobs_max', 'rx_bytes', 'tx_bytes', 'network_seconds', 'reboots']))->toBe([
        'reports' => 2, 'pending_jobs_max' => 9, 'rx_bytes' => 18_600, 'tx_bytes' => 1_860, 'network_seconds' => 1_860, 'reboots' => 0,
    ])
        ->and([(float) $hour->cpu_avg, (float) $hour->cpu_max, (float) $hour->response_ms_avg, (float) $hour->response_ms_max])->toBe([40.0, 60.0, 200.0, 300.0])
        ->and([(float) $hour->db_latency_ms_max, (float) $hour->db_connections_pct_max])->toBe([4.0, 55.0])
        ->and($hour->hour_start->toDateTimeString())->toBe('2026-12-18 10:00:00');
});

it('counts a restart and leaves its traffic out', function () {
    ($this->log)('2026-12-18 10:00:00', ['network' => ['rx' => 5_000, 'tx' => 500], 'uptime' => 90_000]);
    ($this->log)('2026-12-18 10:10:00', ['network' => ['rx' => 100, 'tx' => 10], 'uptime' => 120]);
    ($this->log)('2026-12-18 10:20:00', ['network' => ['rx' => 700, 'tx' => 70], 'uptime' => 720]);

    $hour = ($this->rollups)()->rollupHour($this->system, Carbon::parse('2026-12-18 10:00:00'));

    expect($hour->only(['reboots', 'rx_bytes', 'network_seconds']))->toBe(['reboots' => 1, 'rx_bytes' => 600, 'network_seconds' => 600])
        ->and($hour->last_reboot_at->toDateTimeString())->toBe('2026-12-18 10:08:00');
});

it('rolls up only finished hours with reports, once', function () {
    ($this->log)('2026-12-17 08:10:00');
    ($this->log)('2026-12-18 09:10:00');
    ($this->log)('2026-12-18 12:10:00'); // the hour still running
    ($this->log)('2026-11-01 09:10:00'); // before the backfill window

    expect(($this->rollups)()->rollupPending($this->system, now()))->toBe(2)
        ->and(MonitoredSystemHealthHour::orderBy('hour_start')->pluck('hour_start')->map->toDateTimeString()->all())
        ->toBe(['2026-12-17 08:00:00', '2026-12-18 09:00:00'])
        ->and(($this->rollups)()->rollupPending($this->system, now()))->toBe(0);

    Carbon::setTestNow('2026-12-18 13:00:00');

    expect(($this->rollups)()->rollupPending($this->system, now()))->toBe(1);
});

it('refuses an hour that has not finished', function () {
    ($this->rollups)()->rollupHour($this->system, Carbon::parse('2026-12-18 12:00:00'));
})->throws(InvalidArgumentException::class);

it('is scheduled hourly and allowed from the UI', function () {
    ($this->log)('2026-12-18 09:10:00');

    $this->artisan('health:rollup-hours')->expectsOutputToContain('Rolled up 1 hours')->assertSuccessful();

    expect(ScheduledTask::where('command', 'health:rollup-hours')->value('cron_expression'))->toBe('5 * * * *')
        ->and(ScheduledTask::ALLOWED_COMMANDS)->toContain('health:rollup-hours');
});

it('feeds the 30-day Resources view from the hourly summaries', function () {
    ($this->log)('2026-12-10 09:10:00', ['pending_jobs' => 2, 'uptime' => 500], 30);
    ($this->log)('2026-12-10 09:40:00', ['pending_jobs' => 7, 'uptime' => 2300], 90);
    ($this->log)('2026-12-18 11:10:00', ['uptime' => 9000], 10);
    ($this->rollups)()->rollupPending($this->system, now());

    $resources = app(SiteResourceService::class)->forSystem($this->system, now(), 30);

    expect($resources['source'])->toBe('hourly')
        ->and($resources['points'])->toHaveCount(2)
        ->and($resources['points'][0])->toMatchArray(['cpu' => 60.0, 'pending_jobs' => 7])
        ->and($resources['peaks']['cpu'])->toMatchArray(['value' => 90.0])
        ->and($resources['uptime_seconds'])->toBe(9000);
});

it('samples the reports for longer windows until hours are summarised', function () {
    ($this->log)('2026-12-15 09:10:00');

    $resources = app(SiteResourceService::class)->forSystem($this->system, now(), 7);

    expect($resources['source'])->toBe('reports')
        ->and($resources['points'])->toHaveCount(1);
});
