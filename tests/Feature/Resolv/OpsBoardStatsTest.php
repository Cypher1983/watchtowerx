<?php

declare(strict_types=1);

use App\Enums\Environment;
use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemDailyStat;
use App\Models\MonitoredSystemStatusLog;
use App\Models\User;
use App\Services\Resolv\OpsBoardStatsService;
use App\Services\SystemServices\ConfigService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    // Noon, so the stored days and today's raw stretch never straddle midnight.
    $this->travelTo(Carbon::parse('2026-12-05 12:00:00'));

    $this->linked = fn (string $name) => MonitoredSystem::factory()->create([
        'name' => $name, 'is_active' => true, 'resolv_application_slug' => str($name)->slug()->toString(),
    ]);

    // A rolled-up day: what uptime reads for finished days.
    $this->storeDay = fn (MonitoredSystem $system, string $date, int $observed, int $down) => MonitoredSystemDailyStat::create([
        'monitored_system_id' => $system->id, 'date' => $date,
        'observed_seconds' => $observed, 'down_seconds' => $down, 'http_down_seconds' => $down, 'beacon_down_seconds' => 0,
        'http_checks' => 0, 'http_failed_checks' => 0, 'beacons' => 0, 'confirmed_silences' => 0, 'silences' => 0,
    ]);

    // HTTP checks one minute apart: each Up -> Down is one outage.
    $this->checks = function (MonitoredSystem $system, string $start, array $statuses): void {
        foreach ($statuses as $i => $status) {
            MonitoredSystemStatusLog::factory()->create([
                'monitored_system_id' => $system->id, 'status' => $status, 'source' => 'http',
                'checked_at' => Carbon::parse($start)->addMinutes($i),
            ]);
        }
    };
});

it('weighs uptime by observed time and divides down time by outages', function () {
    $payments = ($this->linked)('Payments API');
    ($this->storeDay)($payments, '2026-12-02', 86400, 600);
    ($this->storeDay)($payments, '2026-12-03', 86400, 1800);
    ($this->checks)($payments, '2026-12-03 10:00', ['Up', 'Down', 'Up', 'Down', 'Up']);

    $portal = ($this->linked)('Portal');
    ($this->storeDay)($portal, '2026-12-03', 86400, 0);
    ($this->checks)($portal, '2026-12-03 14:00', ['Up', 'Down', 'Up']);

    // Not linked to Resolv: not on the board, so not in its figures.
    $unlinked = MonitoredSystem::factory()->create(['is_active' => true]);
    ($this->storeDay)($unlinked, '2026-12-03', 86400, 86400);
    ($this->checks)($unlinked, '2026-12-03 10:00', ['Up', 'Down']);

    expect(app(OpsBoardStatsService::class)->stats())->toBe([
        // 2400 s down of 259200 s observed.
        'uptime_percent' => 99.07,
        // 2400 s over 3 outages.
        'mean_recovery_seconds' => 800,
        'outages' => 3,
        'window_days' => 30,
    ]);
});

it('quotes nothing without enough history', function () {
    $new = ($this->linked)('New site');
    ($this->storeDay)($new, '2026-12-04', 3600, 0);

    expect(app(OpsBoardStatsService::class)->stats())->toMatchArray([
        'uptime_percent' => null,
        'mean_recovery_seconds' => null,
        'outages' => 0,
    ]);
});

it('measures one environment, or all of them', function () {
    $production = ($this->linked)('Payments API');
    ($this->storeDay)($production, '2026-12-03', 86400, 0);

    $staging = ($this->linked)('Payments Staging');
    $staging->update(['env_type' => 'Staging']);
    ($this->storeDay)($staging, '2026-12-03', 86400, 86400);

    $service = app(OpsBoardStatsService::class);

    expect($service->stats(Environment::Production)['uptime_percent'])->toBe(100.0)
        ->and($service->stats(Environment::Staging)['uptime_percent'])->toBe(0.0)
        ->and($service->stats()['uptime_percent'])->toBe(50.0);
});

it('caches the figures for five minutes', function () {
    $payments = ($this->linked)('Payments API');
    ($this->storeDay)($payments, '2026-12-03', 86400, 0);
    $service = app(OpsBoardStatsService::class);

    expect($service->stats()['uptime_percent'])->toBe(100.0);

    ($this->storeDay)($payments, '2026-12-04', 86400, 86400);
    expect($service->stats()['uptime_percent'])->toBe(100.0);

    $this->travel(301)->seconds();
    expect($service->stats()['uptime_percent'])->toBe(50.0);
});

it('sends the figures after the page, and ticket totals across all applications', function () {
    $this->seed(RolePermissionSeeder::class);
    $admin = tap(User::factory()->create())->assignRole('admin');
    ConfigService::set('resolv_integration', true);
    ConfigService::set('resolv_base_url', 'https://resolv.example');
    ConfigService::set('resolv_api_key', 'rsv_SECRET');
    Http::fake([
        'resolv.example/api/v1/tickets?*' => Http::response(['data' => [], 'meta' => ['total' => 0]]),
        'resolv.example/api/v1/applications/summary' => Http::response(['data' => [
            ['slug' => 'payments-api', 'open' => 3, 'pending' => 1, 'urgent' => 1, 'sla_at_risk' => 2, 'sla_breached' => 1],
            ['slug' => 'not-linked', 'open' => 4, 'pending' => 0, 'urgent' => 0, 'sla_at_risk' => 1, 'sla_breached' => 0],
        ]]),
        'resolv.example/api/v1/feedback*' => Http::response(['data' => []]),
    ]);
    $payments = ($this->linked)('Payments API');
    ($this->storeDay)($payments, '2026-12-03', 86400, 0);

    $this->actingAs($admin)->get(route('ops-board.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('board.totals', ['open' => 7, 'pending' => 1, 'sla_at_risk' => 3, 'sla_breached' => 1])
            ->missing('stats')
            ->loadDeferredProps(fn (Assert $reload) => $reload
                ->where('stats.uptime_percent', 100)
                ->where('stats.mean_recovery_seconds', null)));
});

it('has no ticket totals while the integration is off', function () {
    $this->seed(RolePermissionSeeder::class);
    $admin = tap(User::factory()->create())->assignRole('admin');

    $this->actingAs($admin)->get(route('ops-board.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('board.totals', null));
});
