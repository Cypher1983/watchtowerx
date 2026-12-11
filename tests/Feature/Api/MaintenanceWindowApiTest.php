<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    Carbon::setTestNow('2026-12-11 10:00:00');
    $this->seed(RolePermissionSeeder::class);
    $this->manager = tap(User::factory()->create())->assignRole('manager');
    $this->site = MonitoredSystem::factory()->create([
        'maintenance_starts_at' => null,
        'maintenance_ends_at' => null,
        'maintenance_suppress_alerts' => false,
        'maintenance_suppress_status_flips' => false,
    ]);
    $this->url = "/api/v1/systems/{$this->site->id}/maintenance";
});

it('starts a window that mutes the system for the minutes given', function () {
    Sanctum::actingAs($this->manager, ['maintenance:write']);

    $this->postJson($this->url, ['minutes' => 15])
        ->assertOk()
        ->assertJson(['data' => [
            'system_id' => $this->site->id,
            'in_maintenance' => true,
            'starts_at' => Carbon::parse('2026-12-11 10:00:00')->toIso8601String(),
            'ends_at' => Carbon::parse('2026-12-11 10:15:00')->toIso8601String(),
            'suppress_alerts' => true,
            'suppress_status_flips' => false,
        ]]);

    expect($this->site->fresh()->isInMaintenance())->toBeTrue();
});

it('can also hold the status while it deploys', function () {
    Sanctum::actingAs($this->manager, ['maintenance:write']);

    $this->postJson($this->url, ['minutes' => 15, 'suppress_status_flips' => true])->assertOk();

    expect($this->site->fresh()->maintenance_suppress_status_flips)->toBeTrue();
});

it('caps the minutes so a dead pipeline cannot mute a system for good', function (mixed $minutes) {
    Sanctum::actingAs($this->manager, ['maintenance:write']);

    $this->postJson($this->url, ['minutes' => $minutes])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('minutes');

    expect($this->site->fresh()->isInMaintenance())->toBeFalse();
})->with([0, 121, null, 'soon']);

it('refuses a token without the maintenance:write ability', function () {
    Sanctum::actingAs($this->manager, ['systems:status']);

    $this->postJson($this->url, ['minutes' => 15])
        ->assertForbidden()
        ->assertJson(['message' => 'This token lacks the maintenance:write ability.']);

    expect($this->site->fresh()->isInMaintenance())->toBeFalse();
});

it('refuses a token whose owner may not edit monitored systems', function () {
    Sanctum::actingAs(tap(User::factory()->create())->assignRole('viewer'), ['maintenance:write']);

    $this->postJson($this->url, ['minutes' => 15])->assertForbidden();

    expect($this->site->fresh()->isInMaintenance())->toBeFalse();
});

it('refuses a request with no token', function () {
    $this->postJson($this->url, ['minutes' => 15])->assertUnauthorized();
});

it('returns not found for an unknown or deleted system', function () {
    Sanctum::actingAs($this->manager, ['maintenance:write']);
    $this->site->delete();

    $this->postJson($this->url, ['minutes' => 15])->assertNotFound();
    $this->postJson('/api/v1/systems/999999/maintenance', ['minutes' => 15])->assertNotFound();
});

it('creates a token limited to maintenance:write', function () {
    Sanctum::actingAs($this->manager, ['*']);

    $this->postJson('/api/tokens', ['name' => 'GitHub deploy', 'abilities' => ['maintenance:write']])->assertOk();

    expect($this->manager->tokens()->sole()->abilities)->toBe(['maintenance:write']);
});
