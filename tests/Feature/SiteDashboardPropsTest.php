<?php

declare(strict_types=1);

use App\Models\HealthLog;
use App\Models\MonitoredSystem;
use App\Models\User;
use App\Services\MonitoredSystemServices\DashboardAnalyticsService;
use App\Services\MonitoredSystemServices\IncidentCountingService;
use App\Services\MonitoredSystemServices\SiteDashboardService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-11-20 12:00:00');
    $this->site = MonitoredSystem::factory()->create(['name' => 'Shop']);
});

/** A prop as the page receives it, whether built eagerly, lazily or deferred. */
function siteProp(MonitoredSystem $site, string $name): mixed
{
    $prop = app(SiteDashboardService::class)->props($site->id, now()->subDays(7), now(), now())[$name];

    return is_callable($prop) ? app()->call($prop) : $prop;
}

it('samples a day of health logs down to 120, spread across the whole day', function () {
    // One log every 4 minutes for 24 hours: 360 logs, plus one from before the window.
    foreach (range(0, 359) as $i) {
        HealthLog::factory()->for($this->site, 'monitoredSystem')->create(['created_at' => now()->subMinutes(4 * $i)]);
    }
    HealthLog::factory()->for($this->site, 'monitoredSystem')->create(['created_at' => now()->subDays(2)]);

    $logs = collect(siteProp($this->site, 'healthLogs'));

    expect($logs)->toHaveCount(120)
        ->and($logs->first()['timestamp'])->toBe(now()->subMinutes(8)->format('H:i')) // newest first
        ->and($logs->last()['timestamp'])->toBe(now()->subMinutes(4 * 359)->format('H:i'));
});

it('shows the summary first and loads the charts and health history after', function () {
    $this->seed(RolePermissionSeeder::class);
    $viewer = tap(User::factory()->create())->assignRole('viewer');

    $this->actingAs($viewer)->get(route('monitored-sites.show', $this->site))
        ->assertInertia(fn (AssertableInertia $page) => $page->component('MonitoredSites/Show')
            ->has('site')->has('summary')->has('allSystems')->missing('alerts')
            ->missing('uptimeChartData')->missing('errorData')->missing('healthLogs')
            ->loadDeferredProps(['charts', 'health'], fn (AssertableInertia $reload) => $reload
                ->has('uptimeChartData')->has('errorData')->has('healthLogs')));
});

it('builds neither the charts nor the site switcher for the 30-second refresh', function () {
    $this->seed(RolePermissionSeeder::class);
    $viewer = tap(User::factory()->create())->assignRole('viewer');
    // Proxies around real instances: their other methods (and dependencies) stay real.
    $analytics = Mockery::mock(app(DashboardAnalyticsService::class));
    $analytics->shouldNotReceive('getSiteUptimeChartData');
    $this->instance(DashboardAnalyticsService::class, $analytics);
    $incidents = Mockery::mock(app(IncidentCountingService::class));
    $incidents->shouldNotReceive('countOutagesPerDayForSystem');
    $this->instance(IncidentCountingService::class, $incidents);

    $this->actingAs($viewer)->get(route('monitored-sites.show', $this->site))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->reloadOnly(['site', 'systems', 'summary', 'healthLogs', 'systemMetrics', 'dateRange'], fn (AssertableInertia $reload) => $reload
                ->has('site')->has('summary')->has('healthLogs')->missing('allSystems')->missing('uptimeChartData')));
});

it('gives the site switcher only names and status', function () {
    MonitoredSystem::factory()->create(['name' => 'Blog', 'is_online' => false]);

    $systems = collect(siteProp($this->site, 'allSystems'))->map(fn ($system) => $system->getAttributes());

    expect($systems->pluck('name')->all())->toBe(['Blog', 'Shop'])
        ->and(array_keys($systems->first()))->toEqualCanonicalizing(['id', 'name', 'is_online']);
});

it('flags beacon data older than the site silence threshold as silent', function (?string $lastBeacon, bool $silent) {
    $this->site->update([
        'enable_beaconx_monitoring' => true,
        'beacon_silence_threshold_minutes' => 15,
        'last_beacon_at' => $lastBeacon === null ? null : now()->sub($lastBeacon),
    ]);

    expect(siteProp($this->site, 'summary')['beacon_silent'])->toBe($silent);
})->with([
    'fresh' => ['5 minutes', false],
    'past the threshold' => ['20 minutes', true],
    'never reported' => [null, false],
]);

it('lists the reported cron jobs by name, marking those the latest beacon left out', function () {
    $this->site->update(['last_beacon_at' => now()]);
    $this->site->cronJobs()->create([
        'name' => 'reports', 'status' => 'failed', 'exit_code' => 2, 'started_at' => now()->subHour(), 'last_reported_at' => now(),
    ]);
    $this->site->cronJobs()->create([
        'name' => 'backup', 'status' => 'success', 'overdue' => true, 'last_reported_at' => now()->subDay(),
    ]);

    $jobs = siteProp($this->site, 'cronJobs');

    expect(array_column($jobs, 'name'))->toBe(['backup', 'reports'])
        ->and($jobs[0])->toMatchArray(['problem' => 'overdue', 'still_reported' => false])
        ->and($jobs[1])->toMatchArray([
            'status' => 'failed',
            'problem' => 'failed',
            'exit_code' => 2,
            'started_at' => now()->subHour()->toIso8601String(),
            'still_reported' => true,
        ]);
});

it('lists no cron jobs for a system that reports none', function () {
    expect(siteProp($this->site, 'cronJobs'))->toBe([]);
});

it('gives the site page the dashboard figures beside the site record, charts deferred', function () {
    $this->seed(RolePermissionSeeder::class);
    $viewer = tap(User::factory()->create())->assignRole('viewer');

    $this->actingAs($viewer)->get(route('monitored-sites.show', ['monitoredSite' => $this->site->id, 'start_date' => '2026-11-01', 'end_date' => '2026-11-10']))
        ->assertInertia(fn (AssertableInertia $page) => $page->component('MonitoredSites/Show')
            ->where('site.name', 'Shop')
            ->has('summary')->has('cronJobs')->has('allSystems')
            ->where('dateRange.start_date', '2026-11-01')
            ->where('dateRange.end_date', '2026-11-10')
            ->missing('uptimeChartData')->missing('healthLogs')
            ->loadDeferredProps(['charts', 'health'], fn (AssertableInertia $reload) => $reload
                ->has('uptimeChartData')->has('errorData')->has('healthLogs')));
});

it('sends the old dashboard address to the site page, keeping the range', function () {
    $this->seed(RolePermissionSeeder::class);
    $viewer = tap(User::factory()->create())->assignRole('viewer');

    $this->actingAs($viewer)
        ->get(route('monitored-sites.dashboard', ['system_id' => $this->site->id, 'start_date' => '2026-11-01', 'end_date' => '2026-11-10']))
        ->assertRedirect(route('monitored-sites.show', ['monitoredSite' => $this->site->id, 'start_date' => '2026-11-01', 'end_date' => '2026-11-10']));

    $this->actingAs($viewer)->get(route('monitored-sites.dashboard', $this->site->id))
        ->assertRedirect(route('monitored-sites.show', $this->site));
});
