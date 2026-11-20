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
