<?php

declare(strict_types=1);

use App\Models\HealthLog;
use App\Models\MonitoredSystem;
use App\Models\User;
use App\Services\MonitoredSystemServices\SiteResourceService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    Carbon::setTestNow('2026-12-18 12:00:00');
    $this->system = MonitoredSystem::factory()->create();
    $this->log = function (string $at, array $meta = [], float $cpu = 10.0) {
        $log = HealthLog::create([
            'monitored_system_id' => $this->system->id,
            'cpu_usage' => $cpu,
            'ram_usage' => 40,
            'disk_usage' => 60,
            'status' => 'healthy',
            'meta_data' => $meta,
        ]);
        $log->forceFill(['created_at' => $at, 'updated_at' => $at])->save();

        return $log;
    };
    $this->resources = fn (int $days = 1) => app(SiteResourceService::class)->forSystem($this->system, now(), $days);
});

it('returns the window\'s reports oldest first with their metrics', function () {
    ($this->log)('2026-12-18 10:00:00', ['pending_jobs' => 3, 'failed_jobs' => 1, 'avg_response_time' => 120.456, 'database' => ['latency_ms' => 2.5, 'connections_used_pct' => 12], 'sessions' => 4]);
    ($this->log)('2026-12-18 11:00:00', ['pending_jobs' => 0]);
    ($this->log)('2026-12-16 11:00:00'); // outside the day

    $resources = ($this->resources)();

    expect($resources['days'])->toBe(1)
        ->and($resources['points'])->toHaveCount(2)
        ->and($resources['points'][0])->toMatchArray([
            'cpu' => 10.0, 'ram' => 40.0, 'disk' => 60.0,
            'pending_jobs' => 3, 'failed_jobs' => 1, 'sessions' => 4,
            'response_ms' => 120.46, 'db_latency_ms' => 2.5, 'db_connections_pct' => 12.0,
        ])
        ->and($resources['points'][1]['response_ms'])->toBeNull();
});

it('turns the network byte counters into rates, but not across a restart', function () {
    ($this->log)('2026-12-18 10:00:00', ['network' => ['rx' => 1_000, 'tx' => 500]]);
    ($this->log)('2026-12-18 10:01:40', ['network' => ['rx' => 11_000, 'tx' => 2_500]]);
    ($this->log)('2026-12-18 10:03:20', ['network' => ['rx' => 100, 'tx' => 50]]);

    $points = ($this->resources)()['points'];

    expect([$points[0]['rx_bps'], $points[1]['rx_bps'], $points[1]['tx_bps'], $points[2]['rx_bps']])
        ->toBe([null, 100.0, 20.0, null]);
});

it('finds restarts from the uptime and reports the latest uptime', function () {
    ($this->log)('2026-12-18 09:00:00', ['uptime' => 86_400]);
    ($this->log)('2026-12-18 10:00:00', ['uptime' => 90_000]);
    ($this->log)('2026-12-18 11:00:00', ['uptime' => 600]);

    $resources = ($this->resources)();

    expect($resources['reboots'])->toBe([Carbon::parse('2026-12-18 10:50:00')->toIso8601String()])
        ->and($resources['uptime_seconds'])->toBe(600)
        ->and($resources['reported_at'])->toBe(Carbon::parse('2026-12-18 11:00:00')->toIso8601String());
});

it('gives each metric\'s peak', function () {
    ($this->log)('2026-12-18 09:00:00', ['avg_response_time' => 300], 20.0);
    ($this->log)('2026-12-18 10:00:00', ['avg_response_time' => 100], 95.5);

    $peaks = ($this->resources)()['peaks'];

    expect($peaks['cpu'])->toBe(['value' => 95.5, 'at' => Carbon::parse('2026-12-18 10:00:00')->toIso8601String()])
        ->and($peaks['response_ms']['value'])->toBe(300.0)
        ->and($peaks['db_latency_ms'])->toBeNull();
});

it('samples a long window down to its points', function () {
    foreach (range(0, SiteResourceService::POINTS + 59) as $minute) {
        ($this->log)(Carbon::parse('2026-12-18 06:00:00')->addMinutes($minute)->toDateTimeString());
    }

    $points = ($this->resources)()['points'];

    expect($points)->toHaveCount(SiteResourceService::POINTS)
        ->and($points[0]['at'])->toBe(Carbon::parse('2026-12-18 06:00:00')->toIso8601String());
});

it('offers a week and a month, and falls back to a day for any other window', function () {
    ($this->log)('2026-12-14 10:00:00');

    expect(($this->resources)(7)['points'])->toHaveCount(1)
        ->and(($this->resources)(30)['days'])->toBe(30)
        ->and(($this->resources)(14)['days'])->toBe(1);
});

it('gives the site page the resources as a deferred prop for the chosen window', function () {
    $this->seed(RolePermissionSeeder::class);
    $admin = tap(User::factory()->create())->assignRole('admin');
    ($this->log)('2026-12-14 10:00:00');

    $this->actingAs($admin)
        ->get(route('monitored-sites.show', ['monitoredSite' => $this->system, 'resources_days' => 7]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->missing('siteResources')
            ->loadDeferredProps('resources', fn (Assert $reload) => $reload
                ->where('siteResources.days', 7)
                ->has('siteResources.points', 1)));

    $this->actingAs($admin)
        ->get(route('monitored-sites.show', ['monitoredSite' => $this->system, 'resources_days' => 14]))
        ->assertSessionHasErrors('resources_days');
});
