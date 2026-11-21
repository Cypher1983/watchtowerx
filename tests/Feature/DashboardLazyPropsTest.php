<?php

declare(strict_types=1);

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
            ->has('systems')->has('summary')->has('alerts')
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
            ->reloadOnly(['systems', 'alerts', 'telegram', 'summary', 'dateRange'], fn (AssertableInertia $reload) => $reload
                ->has('summary')->has('systems')->missing('uptimeChartData')));
});

it('skips the incident counts when a reload does not need the systems', function () {
    // Once for the first page load; the alerts-only reload must not count again.
    $this->partialMock(IncidentCountingService::class, fn ($mock) => $mock
        ->shouldReceive('countOutagesForSystemsBulk')->once()->passthru());

    $this->actingAs($this->viewer)->get(route('dashboard'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->reloadOnly('alerts', fn (AssertableInertia $reload) => $reload->has('alerts')->missing('systems')));
});
