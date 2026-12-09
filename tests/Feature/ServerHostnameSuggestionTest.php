<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use App\Models\Server;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->manager = tap(User::factory()->create())->assignRole('manager');
    $this->viewer = tap(User::factory()->create())->assignRole('viewer');
});

it('keeps the hostname a beacon reports', function (mixed $reported, ?string $stored) {
    Queue::fake();
    $system = MonitoredSystem::factory()->create([
        'is_active' => true, 'enable_beaconx_monitoring' => true, 'api_token' => 'host-token', 'reported_hostname' => 'before',
    ]);

    $this->postJson('/v1/report', [
        'system' => ['cpu' => 10, 'ram' => 20, 'disk' => 30],
        'meta' => ['hostname' => $reported],
    ], ['X-Beacon-Token' => 'host-token'])->assertOk();

    expect($system->fresh()->reported_hostname)->toBe($stored);
})->with([
    'a hostname, lowercased' => ['Web-01.Example.com', 'web-01.example.com'],
    'not a hostname: kept as before' => ['web 01; drop', 'before'],
    'not a string: kept as before' => [['x'], 'before'],
]);

it('suggests the unassigned apps whose agent reports the server\'s hostname, in full or short', function () {
    $server = Server::factory()->create(['hostname' => 'Web-01.example.com']);
    MonitoredSystem::factory()->create(['name' => 'Shop', 'is_active' => true, 'reported_hostname' => 'web-01']);
    MonitoredSystem::factory()->create(['name' => 'Blog', 'is_active' => true, 'reported_hostname' => 'web-01.example.com']);
    MonitoredSystem::factory()->create(['name' => 'Assigned', 'is_active' => true, 'reported_hostname' => 'web-01', 'server_id' => Server::factory()->create()->id]);
    MonitoredSystem::factory()->create(['name' => 'Elsewhere', 'is_active' => true, 'reported_hostname' => 'web-02']);

    $this->actingAs($this->viewer)->get(route('servers.show', $server))
        ->assertInertia(fn (Assert $page) => $page
            ->has('suggestedSystems', 2)
            ->where('suggestedSystems.0.name', 'Blog')
            ->where('suggestedSystems.1.name', 'Shop'));
});

it('suggests nothing for a server without a hostname', function () {
    $server = Server::factory()->create(['hostname' => null]);
    MonitoredSystem::factory()->create(['is_active' => true, 'reported_hostname' => 'web-01']);

    $this->actingAs($this->viewer)->get(route('servers.show', $server))
        ->assertInertia(fn (Assert $page) => $page->has('suggestedSystems', 0));
});

it('assigns a suggested app to the server, for those who may manage servers', function () {
    $server = Server::factory()->create();
    $system = MonitoredSystem::factory()->create();

    $this->actingAs($this->viewer)->patch(route('servers.assign-system', [$server, $system]))->assertForbidden();
    expect($system->fresh()->server_id)->toBeNull();

    $this->actingAs($this->manager)->patch(route('servers.assign-system', [$server, $system]))
        ->assertRedirect(route('servers.show', $server));
    expect($system->fresh()->server_id)->toBe($server->id);
});
