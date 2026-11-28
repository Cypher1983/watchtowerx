<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemStatusLog;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    Queue::fake();
    $this->seed(RolePermissionSeeder::class);
    $this->admin = tap(User::factory()->create())->assignRole('admin');
});

// A public IP literal: the address guard passes without a DNS lookup.
function checkableSite(array $attributes = []): MonitoredSystem
{
    return MonitoredSystem::factory()->create($attributes + [
        'name' => 'Alpha',
        'url' => 'https://93.184.216.34',
        'type' => 'Website',
        'is_active' => true,
        'http_checks_enabled' => true,
        'http_online' => true,
        'is_online' => true,
        'status' => 'Up',
        'consecutive_failures' => 0,
    ]);
}

it('runs a check and reports the site up with its response time', function () {
    Http::fake(['93.184.216.*' => Http::response('ok', 200)]);
    $site = checkableSite();

    $this->actingAs($this->admin)
        ->post(route('monitored-sites.check', $site))
        ->assertRedirect()
        ->assertSessionHas('success', fn (string $message) => str_starts_with($message, 'Alpha is up'));

    expect(MonitoredSystemStatusLog::where('monitored_system_id', $site->id)->where('status', 'Up')->exists())->toBeTrue();
});

it('says a first failure is not yet an outage', function () {
    Http::fake(['93.184.216.*' => Http::response('', 503)]);
    $site = checkableSite();

    $this->actingAs($this->admin)
        ->post(route('monitored-sites.check', $site))
        ->assertSessionHas('error', fn (string $message) => str_contains($message, 'marked down only after repeated failures'));

    expect($site->fresh()->is_online)->toBeTrue();
});

it('reports a confirmed outage as down', function () {
    Http::fake(['93.184.216.*' => Http::response('', 503)]);
    $site = checkableSite(['consecutive_failures' => 1]);

    $this->actingAs($this->admin)
        ->post(route('monitored-sites.check', $site))
        ->assertSessionHas('error', fn (string $message) => str_starts_with($message, 'Alpha is down'));

    expect($site->fresh()->is_online)->toBeFalse();
});

it('does not let a viewer run a check', function () {
    Http::fake();
    $viewer = tap(User::factory()->create())->assignRole('viewer');

    $this->actingAs($viewer)
        ->post(route('monitored-sites.check', checkableSite()))
        ->assertForbidden();

    Http::assertNothingSent();
});

it('refuses a paused site without contacting it', function () {
    Http::fake();

    $this->actingAs($this->admin)
        ->post(route('monitored-sites.check', checkableSite(['is_active' => false])))
        ->assertSessionHas('error', fn (string $message) => str_contains($message, 'not being checked over HTTP'));

    Http::assertNothingSent();
});

it('allows one check per site at a time', function () {
    Http::fake(['93.184.216.*' => Http::response('ok', 200)]);
    $site = checkableSite();

    $this->actingAs($this->admin)->post(route('monitored-sites.check', $site))->assertSessionHas('success');
    $this->actingAs($this->admin)->post(route('monitored-sites.check', $site))
        ->assertSessionHas('error', fn (string $message) => str_contains($message, 'checked a moment ago'));

    Http::assertSentCount(1);
});
