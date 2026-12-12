<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use App\Models\Server;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->viewer = tap(User::factory()->create())->assignRole('viewer');

    $this->hostWith = function (string $name, ?array $osUpdates, array $siteAttributes = []): Server {
        $server = Server::factory()->create(['name' => $name]);
        $site = MonitoredSystem::factory()->create($siteAttributes + [
            'server_id' => $server->id, 'name' => "{$name} site", 'is_active' => true,
            'enable_beaconx_monitoring' => true, 'env_type' => 'Production',
        ]);
        $site->agentSnapshots()->create([
            'hash' => hash('sha256', $name),
            'facts' => array_filter(['runtime' => ['php' => '8.4.1'], 'os_updates' => $osUpdates]),
            'first_seen_at' => now(), 'last_seen_at' => now(),
        ]);

        return $server;
    };
});

it('lists the servers with security updates or a reboot waiting, with the charts', function () {
    $web = ($this->hostWith)('Web', ['security' => 4, 'pending' => 9, 'reboot_required' => false]);
    $mail = ($this->hostWith)('Mail', ['reboot_required' => true]);
    ($this->hostWith)('Quiet', ['security' => 0, 'pending' => 3, 'reboot_required' => false]);
    ($this->hostWith)('Old agent', null);

    $this->actingAs($this->viewer)->get(route('dashboard'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->missing('osUpdates')
            ->loadDeferredProps('charts', fn (AssertableInertia $reload) => $reload
                ->where('osUpdates', [
                    ['id' => $mail->id, 'name' => 'Mail', 'security' => null, 'pending' => null, 'reboot_required' => true],
                    ['id' => $web->id, 'name' => 'Web', 'security' => 4, 'pending' => 9, 'reboot_required' => false],
                ])));
});

it('leaves out servers whose sites the dashboard does not list', function () {
    ($this->hostWith)('Staging box', ['security' => 2], ['env_type' => 'Staging']);

    $this->actingAs($this->viewer)->get(route('dashboard'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->loadDeferredProps('charts', fn (AssertableInertia $reload) => $reload->where('osUpdates', [])));
});
