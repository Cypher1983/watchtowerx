<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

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

it('shows the full token only once, right after regeneration, to users who may rotate it', function () {
    $manager = tap(User::factory()->create())->assignRole('manager');

    // Stored hashed: a plain visit to the edit page cannot show it.
    $this->actingAs($manager)->get(route('monitored-sites.edit', $this->system))
        ->assertInertia(fn ($page) => $page->where('apiToken', null));

    $response = $this->actingAs($manager)->followingRedirects()
        ->post(route('monitored-sites.regenerate-api-token', $this->system));
    $newToken = $response->viewData('page')['props']['apiToken'];

    expect($newToken)->toStartWith('ms_'.$this->system->id.'_')
        ->and($this->system->fresh()->hasValidToken($newToken))->toBeTrue()
        ->and($this->system->fresh()->hasValidToken($this->token))->toBeFalse();

    $this->actingAs($manager)->get(route('monitored-sites.edit', $this->system))
        ->assertInertia(fn ($page) => $page->where('apiToken', null));
});

it('never lets a user without rotate rights see a new token', function () {
    $editor = User::factory()->create();
    $editor->givePermissionTo(['view monitored systems', 'update monitored systems']);

    $this->actingAs($editor)->withSession(['newApiToken' => 'ms_1_leaked'])
        ->get(route('monitored-sites.edit', $this->system))
        ->assertInertia(fn ($page) => $page->where('apiToken', null));
});

it('stores only a hash of the token', function () {
    $stored = MonitoredSystem::whereKey($this->system->id)->value('api_token');

    expect($stored)->toBe(hash('sha256', $this->token))
        ->and($stored)->not->toContain('ms_');
});

it('hashes existing plaintext tokens in place so agents keep working', function () {
    $legacy = MonitoredSystem::factory()->create(['enable_beaconx_monitoring' => true, 'is_active' => true]);
    $plaintext = 'ms_'.$legacy->id.'_'.str_repeat('a', 64);
    DB::table('monitored_systems')->where('id', $legacy->id)->update(['api_token' => $plaintext, 'api_token_hint' => null]);

    $migration = require database_path('migrations/2026_11_20_000002_hash_existing_beacon_tokens.php');
    $migration->up();
    $migration->up();

    expect($legacy->fresh()->hasValidToken($plaintext))->toBeTrue()
        ->and($legacy->fresh()->api_token_hint)->toBe(substr($plaintext, 0, 8).'…');
    $this->postJson('/v1/report', ['system' => ['ram' => 10, 'disk' => 20]], ['X-Beacon-Token' => $plaintext])->assertOk();
});
