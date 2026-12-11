<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use App\Models\Server;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->manager = tap(User::factory()->create())->assignRole('manager');
    $this->viewer = tap(User::factory()->create())->assignRole('viewer');
});

function reportOn(Server $server, array $runtime = [], array $host = []): void
{
    $site = MonitoredSystem::factory()->create(['server_id' => $server->id, 'is_active' => true, 'enable_beaconx_monitoring' => true]);
    $site->agentSnapshots()->create([
        'hash' => hash('sha256', $site->id.json_encode([$runtime, $host])),
        'facts' => [
            'host' => ['cpu_cores' => 8, 'ram_total_mb' => 15731, 'disk_total_gb' => 157.4, ...$host],
            'runtime' => ['php' => '8.4.27', 'os_name' => 'AlmaLinux', 'os_version' => '8.10', ...$runtime],
        ],
        'first_seen_at' => now(), 'last_seen_at' => now(),
    ]);
}

it('applies only the chosen reported values', function () {
    $server = Server::factory()->create(['cpu_cores' => 4, 'ram_gb' => 8, 'os' => 'CentOS', 'web_server' => 'LiteSpeed']);
    reportOn($server);

    $this->actingAs($this->manager)
        ->patch(route('servers.apply-reported-specs', $server), ['fields' => ['cpu_cores', 'os']])
        ->assertRedirect(route('servers.show', $server))
        ->assertSessionHas('message', 'Applied 2 reported values.');

    expect($server->fresh())
        ->cpu_cores->toBe(8)
        ->os->toBe('AlmaLinux')
        ->ram_gb->toBe(8)
        ->web_server->toBe('LiteSpeed');
});

it('takes the values from the reports, never from the request', function () {
    $server = Server::factory()->create(['cpu_cores' => 4]);
    reportOn($server);

    $this->actingAs($this->manager)->patch(route('servers.apply-reported-specs', $server), [
        'fields' => ['cpu_cores'],
        'cpu_cores' => 999,
        'name' => 'renamed',
    ]);

    expect($server->fresh())->cpu_cores->toBe(8)->name->not->toBe('renamed');
});

it('skips a field the sites disagree on', function () {
    $server = Server::factory()->create(['php_version' => '8.3']);
    reportOn($server);
    reportOn($server, ['php' => '8.2.35']);

    $this->actingAs($this->manager)
        ->patch(route('servers.apply-reported-specs', $server), ['fields' => ['php_version']])
        ->assertSessionHas('message', 'Nothing to apply: the reports changed or the sites disagree.');

    expect($server->fresh()->php_version)->toBe('8.3');
});

it('refuses fields BeaconX does not fill in', function () {
    $server = Server::factory()->create();

    $this->actingAs($this->manager)
        ->patch(route('servers.apply-reported-specs', $server), ['fields' => ['web_server', 'name']])
        ->assertSessionHasErrors(['fields.0', 'fields.1']);
});

it('does not let a viewer apply reported values', function () {
    $server = Server::factory()->create(['cpu_cores' => 4]);
    reportOn($server);

    $this->actingAs($this->viewer)
        ->patch(route('servers.apply-reported-specs', $server), ['fields' => ['cpu_cores']])
        ->assertForbidden();

    expect($server->fresh()->cpu_cores)->toBe(4);
});
