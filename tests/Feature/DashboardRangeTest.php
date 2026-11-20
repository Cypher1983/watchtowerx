<?php

declare(strict_types=1);

use App\Http\Requests\DashboardRangeRequest;
use App\Models\MonitoredSystem;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->admin = tap(User::factory()->create())->assignRole('admin');
    $this->site = MonitoredSystem::factory()->create();
    $this->travelTo('2026-11-20 12:00:00');
});

dataset('dashboards', [
    'main' => fn () => route('dashboard'),
    'site' => fn () => route('monitored-sites.dashboard', test()->site->id),
]);

it('rejects a malformed date instead of failing', function (string $url) {
    $this->actingAs($this->admin)->get($url.'?start_date=not-a-date')
        ->assertSessionHasErrors('start_date');
})->with('dashboards');

it('caps a long range to the most recent year', function (string $url) {
    $this->actingAs($this->admin)->get($url.'?start_date=2020-01-01&end_date=2026-11-19')
        ->assertInertia(fn ($page) => $page
            ->where('dateRange.start_date', now()->subDay()->subDays(DashboardRangeRequest::MAX_RANGE_DAYS)->format('Y-m-d'))
            ->where('dateRange.end_date', '2026-11-19'));
})->with('dashboards');

it('keeps a normal range as chosen', function (string $url) {
    $this->actingAs($this->admin)->get($url.'?start_date=2026-11-01&end_date=2026-11-10')
        ->assertInertia(fn ($page) => $page
            ->where('dateRange.start_date', '2026-11-01')
            ->where('dateRange.end_date', '2026-11-10'));
})->with('dashboards');
