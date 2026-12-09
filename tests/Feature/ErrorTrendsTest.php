<?php

declare(strict_types=1);

use App\Models\Error;
use App\Models\MonitoredSystem;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

function errorOn(MonitoredSystem $site, string $code, string $message, string $when): void
{
    Error::create([
        'system_id' => $site->id,
        'error_code' => $code,
        'error_type' => 'HTTP',
        'error_message' => $message,
        'occurred_at' => Carbon::parse($when),
    ]);
}

it('gives each grouped error a count per day for the last 7 days', function () {
    $this->seed(RolePermissionSeeder::class);
    $this->travelTo(Carbon::parse('2026-11-27 12:00:00'));
    $site = MonitoredSystem::factory()->create();

    errorOn($site, '503', 'Service Unavailable', '2026-11-27 09:00');
    errorOn($site, '503', 'Service Unavailable', '2026-11-27 10:00');
    errorOn($site, '503', 'Service Unavailable', '2026-11-25 08:00');
    errorOn($site, '503', 'Service Unavailable', '2026-11-10 08:00'); // older than the trend
    errorOn($site, '404', 'Not Found', '2026-11-21 08:00');           // first day of the trend

    $this->actingAs(tap(User::factory()->create())->assignRole('admin'))
        ->get(route('errors.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('errors.data', function ($groups) {
                $byCode = collect($groups)->keyBy('error_code');

                return $byCode['503']['trend'] === [0, 0, 0, 0, 1, 0, 2]
                    && $byCode['503']['count'] === 4
                    && $byCode['404']['trend'] === [1, 0, 0, 0, 0, 0, 0];
            }));
});

it('lists the errors and sites of the environment asked for, production by default', function () {
    $this->seed(RolePermissionSeeder::class);
    $live = MonitoredSystem::factory()->create(['env_type' => 'Production']);
    $stage = MonitoredSystem::factory()->create(['env_type' => 'Staging']);
    errorOn($live, '500', 'Live failure', 'now');
    errorOn($stage, '502', 'Stage failure', 'now');
    $admin = tap(User::factory()->create())->assignRole('admin');

    $this->actingAs($admin)->get(route('errors.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('errors.data', 1)
            ->where('errors.data.0.error_message', 'Live failure')
            ->has('sites', 1));

    $this->actingAs($admin)->get(route('errors.index', ['env' => 'staging', 'view' => 'individual']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('errors.data', 1)
            ->where('errors.data.0.system_env_type', 'Staging'));

    $this->actingAs($admin)->get(route('errors.index', ['env' => 'all']))
        ->assertInertia(fn (AssertableInertia $page) => $page->has('errors.data', 2)->has('sites', 2));
});
