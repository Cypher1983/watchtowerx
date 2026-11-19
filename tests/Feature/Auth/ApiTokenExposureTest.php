<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->system = MonitoredSystem::factory()->create(['enable_beaconx_monitoring' => true]);
    $this->token = $this->system->generateApiToken();
});

it('never sends beacon tokens in listings, only a masked hint', function () {
    $viewer = tap(User::factory()->create())->assignRole('viewer');

    $response = $this->actingAs($viewer)->get(route('monitored-sites.index'))->assertOk();

    expect($response->getContent())->not->toContain($this->token)
        ->and($this->system->fresh()->toArray())->not->toHaveKey('api_token')
        ->and($this->system->fresh()->api_token_hint)->toBe(substr($this->token, 0, 8).'…');
});

it('gives the full token on the edit page only to users who may rotate it', function () {
    $editor = User::factory()->create();
    $editor->givePermissionTo(['view monitored systems', 'update monitored systems']);

    $this->actingAs($editor)->get(route('monitored-sites.edit', $this->system))
        ->assertInertia(fn ($page) => $page->where('apiToken', null));

    $manager = tap(User::factory()->create())->assignRole('manager');

    $this->actingAs($manager)->get(route('monitored-sites.edit', $this->system))
        ->assertInertia(fn ($page) => $page->where('apiToken', $this->token));
});
