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
    $this->seed(RolePermissionSeeder::class);
    $this->user = tap(User::factory()->create())->assignRole('viewer');
    $this->linked = fn (array $attributes = []) => MonitoredSystem::factory()->create([
        'is_active' => true,
        'is_online' => true,
        'last_checked_at' => now(),
        'resolv_application_slug' => 'payments-api',
        ...$attributes,
    ]);
});

it('returns the state of each linked system', function () {
    Carbon::setTestNow('2026-12-03 09:42:00');
    ($this->linked)([
        'name' => 'Payments API',
        'url' => 'https://secret-host.example',
        'is_online' => false,
        'http_online' => false,
        'beacon_online' => true,
        'last_downtime_at' => '2026-12-03 09:28:04',
        'uptime_30d' => 99.71,
    ]);
    Sanctum::actingAs($this->user, ['systems:status']);

    $response = $this->getJson('/api/v1/systems/status')->assertOk();

    expect($response->json('data'))->toHaveCount(1)
        ->and($response->json('data.0'))->toMatchArray([
            'application' => 'payments-api',
            'name' => 'Payments API',
            'state' => 'down',
            'down_since' => Carbon::parse('2026-12-03 09:28:04')->toIso8601String(),
            'acknowledged' => false,
            'in_maintenance' => false,
            'http_online' => false,
            'beacon_online' => true,
            'uptime_30d' => 99.71,
        ])
        ->and($response->json('generated_at'))->not->toBeNull()
        ->and($response->getContent())->not->toContain('secret-host');
});

it('reports up, maintenance and never-checked systems', function () {
    ($this->linked)(['name' => 'Up']);
    ($this->linked)(['name' => 'Maintenance', 'maintenance_starts_at' => now()->subHour(), 'maintenance_ends_at' => now()->addHour()]);
    ($this->linked)(['name' => 'Unknown', 'last_checked_at' => null, 'last_beacon_at' => null]);
    Sanctum::actingAs($this->user, ['systems:status']);

    $states = collect($this->getJson('/api/v1/systems/status')->json('data'))->pluck('state', 'name');

    expect($states->all())->toBe(['Maintenance' => 'maintenance', 'Unknown' => 'unknown', 'Up' => 'up']);
});

it('marks an acknowledged outage', function () {
    ($this->linked)(['is_online' => false, 'last_downtime_at' => now()->subMinutes(10), 'outage_acknowledged_at' => now()->subMinutes(5)]);
    Sanctum::actingAs($this->user, ['systems:status']);

    expect($this->getJson('/api/v1/systems/status')->json('data.0.acknowledged'))->toBeTrue();
});

it('never exposes systems without a link, or inactive ones', function () {
    ($this->linked)(['name' => 'Linked']);
    ($this->linked)(['name' => 'Unlinked', 'resolv_application_slug' => null]);
    ($this->linked)(['name' => 'Inactive', 'is_active' => false]);
    Sanctum::actingAs($this->user, ['systems:status']);

    $names = collect($this->getJson('/api/v1/systems/status')->json('data'))->pluck('name')->all();

    expect($names)->toBe(['Linked']);
});

it('filters by application slugs', function () {
    ($this->linked)(['name' => 'Payments']);
    ($this->linked)(['name' => 'Billing', 'resolv_application_slug' => 'billing']);
    ($this->linked)(['name' => 'Portal', 'resolv_application_slug' => 'portal']);
    Sanctum::actingAs($this->user, ['systems:status']);

    $names = collect($this->getJson('/api/v1/systems/status?application=billing,%20portal')->json('data'))->pluck('name')->all();

    expect($names)->toBe(['Billing', 'Portal']);
});

it('refuses a token without the systems:status ability', function () {
    Sanctum::actingAs($this->user, ['something:else']);

    $this->getJson('/api/v1/systems/status')
        ->assertForbidden()
        ->assertJson(['message' => 'This token lacks the systems:status ability.']);
});

it('refuses a token whose owner may not view monitored systems', function () {
    Sanctum::actingAs(User::factory()->create(), ['systems:status']);

    $this->getJson('/api/v1/systems/status')->assertForbidden();
});

it('refuses a request with no token', function () {
    $this->getJson('/api/v1/systems/status')->assertUnauthorized();
});

it('creates a token limited to systems:status', function () {
    Sanctum::actingAs($this->user, ['*']);

    $this->postJson('/api/tokens', ['name' => 'Resolv', 'abilities' => ['systems:status']])->assertOk();

    expect($this->user->tokens()->sole()->abilities)->toBe(['systems:status']);
});

it('refuses abilities outside the allowlist', function () {
    Sanctum::actingAs($this->user, ['*']);

    $this->postJson('/api/tokens', ['name' => 'Resolv', 'abilities' => ['*']])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('abilities.0');
});
