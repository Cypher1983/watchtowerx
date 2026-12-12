<?php

declare(strict_types=1);

use App\Models\Alert;
use App\Models\MonitoredSystem;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('lists the real alerts, newest first, with their system and type', function () {
    $this->seed(RolePermissionSeeder::class);
    $viewer = tap(User::factory()->create())->assignRole('viewer');
    $system = MonitoredSystem::factory()->create(['name' => 'Billing API']);

    Alert::create(['system_id' => $system->id, 'alert_type' => 'Info', 'message' => 'Site back online']);
    $this->travel(1)->minutes();
    Alert::create(['system_id' => $system->id, 'alert_type' => 'Critical', 'message' => 'Site down']);

    $this->actingAs($viewer)->get(route('recent-alerts'))
        ->assertInertia(fn ($page) => $page->component('RecentAlerts')
            ->has('alerts', 2)
            ->where('alerts.0.message', 'Site down')
            ->where('alerts.0.alert_type', 'Critical')
            ->where('alerts.0.system.name', 'Billing API'));
});

it('lists the alerts of the environment asked for, production by default', function () {
    $this->seed(RolePermissionSeeder::class);
    $viewer = tap(User::factory()->create())->assignRole('viewer');
    $live = MonitoredSystem::factory()->create(['env_type' => 'Production']);
    $stage = MonitoredSystem::factory()->create(['env_type' => 'Staging']);
    Alert::create(['system_id' => $live->id, 'alert_type' => 'Info', 'message' => 'live']);
    Alert::create(['system_id' => $stage->id, 'alert_type' => 'Info', 'message' => 'stage']);

    $this->actingAs($viewer)->get(route('recent-alerts'))
        ->assertInertia(fn ($page) => $page->has('alerts', 1)->where('alerts.0.message', 'live'));

    $this->actingAs($viewer)->get(route('recent-alerts', ['env' => 'staging']))
        ->assertInertia(fn ($page) => $page->has('alerts', 1)->where('alerts.0.system.env_type', 'Staging'));

    $this->actingAs($viewer)->get(route('recent-alerts', ['env' => 'all']))
        ->assertInertia(fn ($page) => $page->has('alerts', 2));
});

it('lists the newest hundred alerts', function () {
    $this->seed(RolePermissionSeeder::class);
    $viewer = tap(User::factory()->create())->assignRole('viewer');
    $system = MonitoredSystem::factory()->create();
    $oldest = Alert::create(['system_id' => $system->id, 'alert_type' => 'Info', 'message' => 'oldest']);
    $this->travel(1)->minutes();
    foreach (range(1, 100) as $n) {
        Alert::create(['system_id' => $system->id, 'alert_type' => 'Info', 'message' => "alert {$n}"]);
    }

    $this->actingAs($viewer)->get(route('recent-alerts'))
        ->assertInertia(fn ($page) => $page->has('alerts', 100)
            ->where('alerts', fn ($alerts) => collect($alerts)->doesntContain('id', $oldest->id)));
});
