<?php

declare(strict_types=1);

use App\Models\Alert;
use App\Models\MonitoredSystem;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->admin = tap(User::factory()->create())->assignRole('admin');

    $site = fn (string $name, string $env, array $overrides = []) => MonitoredSystem::factory()->create([
        'name' => $name, 'env_type' => $env, 'is_active' => true, 'status' => 'Up', 'is_online' => true,
        'enable_beaconx_monitoring' => false, ...$overrides,
    ]);

    $this->live = $site('Live shop', 'Production');
    $this->stage = $site('Stage shop', 'Staging', ['status' => 'Down', 'is_online' => false, 'http_online' => false]);
    $site('Paused stage', 'Staging', ['is_active' => false]);

    Alert::create(['system_id' => $this->live->id, 'alert_type' => 'Info', 'message' => 'live event']);
    Alert::create(['system_id' => $this->stage->id, 'alert_type' => 'Warning', 'message' => 'stage event']);
});

it('shows production on the Overview by default', function () {
    $this->actingAs($this->admin)->get(route('dashboard'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('systems', 1)
            ->where('systems.0.name', 'Live shop')
            ->where('summary.down_now', 0)
            ->where('summary.paused_systems', 0)
            ->where('summary.total_active_systems', 1)
            ->has('recentAlerts', 1)
            ->where('recentAlerts.0.message', 'live event'));
});

it('shows the environment asked for, or every one', function () {
    $this->actingAs($this->admin)->get(route('dashboard', ['env' => 'staging']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('systems', 1)
            ->where('systems.0.name', 'Stage shop')
            ->where('summary.down_now', 1)
            ->where('summary.paused_systems', 1)
            ->where('recentAlerts.0.message', 'stage event'));

    $this->actingAs($this->admin)->get(route('dashboard', ['env' => 'all']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('systems', 2)
            ->where('summary.total_active_systems', 2)
            ->has('recentAlerts', 2));
});
