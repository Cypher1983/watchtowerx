<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

it('requires view system settings to open settings', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('settings.index'))
        ->assertForbidden();

    $this->actingAs(tap(User::factory()->create())->assignRole('viewer'))
        ->get(route('settings.index'))
        ->assertOk();
});

it('requires view dashboard to open the dashboard', function () {
    $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertForbidden();
    $this->actingAs(tap(User::factory()->create())->assignRole('viewer'))->get(route('dashboard'))->assertOk();
});

it('requires update system settings to open the email test page', function () {
    $this->actingAs(tap(User::factory()->create())->assignRole('viewer'))
        ->get(route('settings.email-test.index'))
        ->assertForbidden();
    $this->actingAs(tap(User::factory()->create())->assignRole('admin'))
        ->get(route('settings.email-test.index'))
        ->assertRedirect(route('settings.index', ['tab' => 'email']));
});

it('requires update system settings to change settings', function () {
    $viewer = tap(User::factory()->create())->assignRole('viewer');

    $this->actingAs($viewer)
        ->patch(route('settings.update-monitoring'), [
            'url_monitor_timeout_seconds' => 15,
            'beacon_silence_threshold_minutes' => 7,
            'resource_alert_thresholds' => [50, 75, 90],
        ])
        ->assertForbidden();

    $admin = tap(User::factory()->create())->assignRole('admin');

    $this->actingAs($admin)
        ->patch(route('settings.update-monitoring'), [
            'url_monitor_timeout_seconds' => 15,
            'beacon_silence_threshold_minutes' => 7,
            'resource_alert_thresholds' => [50, 75, 90],
        ])
        ->assertRedirect();
});
