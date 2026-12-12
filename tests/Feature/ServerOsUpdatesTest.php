<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use App\Models\Server;
use App\Models\User;
use App\Services\ServerSpecService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->viewer = tap(User::factory()->create())->assignRole('viewer');
    $this->server = Server::factory()->create();

    $this->reporting = function (string $name, ?array $osUpdates, $seenAt, array $attributes = []): MonitoredSystem {
        $system = MonitoredSystem::factory()->create($attributes + [
            'server_id' => $this->server->id, 'name' => $name, 'is_active' => true, 'enable_beaconx_monitoring' => true,
        ]);
        $system->agentSnapshots()->create([
            'hash' => hash('sha256', $name),
            'facts' => array_filter(['runtime' => ['php' => '8.4.1'], 'os_updates' => $osUpdates]),
            'first_seen_at' => $seenAt, 'last_seen_at' => $seenAt,
        ]);

        return $system;
    };

    $this->showProps = fn () => $this->actingAs($this->viewer)->get(route('servers.show', $this->server));
});

it('shows the OS updates of the newest report from the server\'s sites', function () {
    ($this->reporting)('Blog', ['reboot_required' => false, 'pending' => 3, 'security' => 0, 'checked_at' => '2026-12-10T06:00:00Z'], now()->subHours(3));
    ($this->reporting)('Shop', ['reboot_required' => true, 'pending' => 12, 'security' => 5, 'checked_at' => '2026-12-11T06:00:00Z'], now()->subMinute());

    ($this->showProps)()->assertInertia(fn (Assert $page) => $page
        ->where('osUpdates.system', 'Shop')
        ->where('osUpdates.reboot_required', true)
        ->where('osUpdates.pending', 12)
        ->where('osUpdates.security', 5)
        ->where('osUpdates.checked_at', '2026-12-11T06:00:00Z'));
});

it('reads a report that left some values out', function () {
    ($this->reporting)('Shop', ['reboot_required' => true], now());

    ($this->showProps)()->assertInertia(fn (Assert $page) => $page
        ->where('osUpdates.reboot_required', true)
        ->where('osUpdates.pending', null)
        ->where('osUpdates.checked_at', null));
});

it('shows no OS updates without a recent report from an active site', function () {
    ($this->reporting)('Old report', ['pending' => 1], now()->subDays(8));
    ($this->reporting)('Retired', ['pending' => 2], now(), ['is_active' => false]);
    ($this->reporting)('Before 9.3', null, now());

    ($this->showProps)()->assertInertia(fn (Assert $page) => $page->where('osUpdates', null));
});

it('reads the OS updates of several servers with one snapshot query', function () {
    $other = Server::factory()->create();
    ($this->reporting)('Shop', ['security' => 5], now());
    ($this->reporting)('Mail', ['reboot_required' => true], now(), ['server_id' => $other->id]);

    DB::enableQueryLog();
    $updates = app(ServerSpecService::class)->reportedOsUpdatesForServers([$this->server->id, $other->id]);
    $snapshotQueries = collect(DB::getQueryLog())->filter(fn ($query) => str_contains($query['query'], 'monitored_system_agent_snapshots'));

    expect($updates[$this->server->id]['security'])->toBe(5)
        ->and($updates[$other->id]['reboot_required'])->toBeTrue()
        ->and($snapshotQueries)->toHaveCount(1);
});

it('takes each site\'s newest snapshot, even when an older one reported updates', function () {
    $shop = ($this->reporting)('Shop', ['security' => 5], now()->subHour());
    $shop->agentSnapshots()->create([
        'hash' => hash('sha256', 'newer'), 'facts' => ['runtime' => ['php' => '8.4.2']],
        'first_seen_at' => now(), 'last_seen_at' => now(),
    ]);

    expect(app(ServerSpecService::class)->reportedOsUpdatesForServers([$this->server->id]))->toBe([]);
});
