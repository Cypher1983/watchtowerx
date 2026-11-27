<?php

declare(strict_types=1);

use App\Models\Alert;
use App\Models\MonitoredSystem;
use App\Models\User;
use App\Services\MonitoredSystemServices\DashboardAnalyticsService;
use App\Services\MonitoredSystemServices\IncidentCountingService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->viewer = tap(User::factory()->create())->assignRole('viewer');
});

it('renders without the charts and loads them in a follow-up request', function () {
    $this->actingAs($this->viewer)->get(route('dashboard'))
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Dashboard')
            ->has('systems')->has('summary')->missing('alerts')->missing('telegram')
            ->missing('uptimeChartData')->missing('errorsPerIspChartData')
            ->loadDeferredProps('charts', fn (AssertableInertia $reload) => $reload
                ->has('uptimeChartData')->has('errorsPerIspChartData')));
});

it('builds no charts when the auto-refresh asks for the live props only', function () {
    $this->partialMock(DashboardAnalyticsService::class, function ($mock) {
        $mock->shouldNotReceive('getUptimeChartData');
        $mock->shouldNotReceive('getErrorsPerIspChartData');
    });

    $this->actingAs($this->viewer)->get(route('dashboard'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->reloadOnly(['systems', 'summary', 'dateRange'], fn (AssertableInertia $reload) => $reload
                ->has('summary')->has('systems')->missing('uptimeChartData')));
});

it('skips the incident counts when a reload does not need the systems', function () {
    // Once for the first page load; the date-range-only reload must not count again.
    $this->partialMock(IncidentCountingService::class, fn ($mock) => $mock
        ->shouldReceive('countOutagesForSystemsBulk')->once()->passthru());

    $this->actingAs($this->viewer)->get(route('dashboard'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->reloadOnly('dateRange', fn (AssertableInertia $reload) => $reload->has('dateRange')->missing('systems')));
});

it('loads the daily status strips with the charts, ending today', function () {
    $site = MonitoredSystem::factory()->create(['is_active' => true]);

    $this->actingAs($this->viewer)->get(route('dashboard'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->missing('dailyStatus')
            ->loadDeferredProps('charts', fn (AssertableInertia $reload) => $reload
                ->where("dailyStatus.{$site->id}", fn ($days) => collect($days)->last()['date'] === now()->toDateString())));
});

it('lists the six latest alerts, newest first', function () {
    $site = MonitoredSystem::factory()->create(['is_active' => true]);
    foreach (range(1, 8) as $n) {
        Alert::create(['system_id' => $site->id, 'alert_type' => 'Info', 'message' => "Alert {$n}"])
            ->forceFill(['created_at' => now()->subMinutes(10 - $n)])->save();
    }

    $this->actingAs($this->viewer)->get(route('dashboard'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('recentAlerts', 6)
            ->where('recentAlerts.0.message', 'Alert 8')
            ->where('recentAlerts.0.system.name', $site->name));
});
