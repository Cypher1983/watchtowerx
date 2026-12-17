<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use App\Models\SecurityFinding;
use App\Models\Server;
use App\Services\Security\FindingData;
use App\Services\Security\Sources\HostExposureSource;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->site = MonitoredSystem::factory()->create(['is_active' => true, 'enable_beaconx_monitoring' => true, 'isp_id' => null]);
});

/**
 * @param  array<string, mixed>  $security
 */
function reportHostExposure(MonitoredSystem $site, array $security): void
{
    $facts = ['runtime' => ['php' => '8.4.1'], 'security' => $security];

    $site->agentSnapshots()->create([
        'hash' => hash('sha256', json_encode($facts)), 'facts' => $facts,
        'first_seen_at' => now(), 'last_seen_at' => now(),
    ]);
}

/**
 * @return array<string, FindingData>
 */
function hostExposureFindings(): array
{
    return collect([...app(HostExposureSource::class)->collect()])->keyBy('fingerprint')->all();
}

it('finds service ports listening on a public address', function () {
    reportHostExposure($this->site, ['listening_ports' => [
        ['address' => '0.0.0.0', 'port' => 22],
        ['address' => '0.0.0.0', 'port' => 80],
        ['address' => '0.0.0.0', 'port' => 3306],
        ['address' => '::', 'port' => 3306],
        ['address' => '203.0.113.10', 'port' => 6379],
        ['address' => '10.0.0.5', 'port' => 5432],
        ['address' => 'fe80::1', 'port' => 11211],
        ['address' => '::', 'port' => 2375],
    ]]);

    $findings = hostExposureFindings();

    expect(array_keys($findings))->toBe(['port:2375', 'port:3306', 'port:6379'])
        ->and($findings['port:2375']->severity)->toBe('critical')
        ->and($findings['port:3306'])
        ->severity->toBe('high')
        ->title->toBe('MySQL/MariaDB listens on a public address (port 3306)')
        ->details->toBe(['port' => 3306, 'addresses' => ['0.0.0.0', '::']]);
});

it('rates the SSH login settings', function (array $ssh, array $expected) {
    reportHostExposure($this->site, ['ssh' => $ssh]);

    expect(collect(hostExposureFindings())->map->severity->all())->toBe($expected);
})->with([
    'root with a password, passwords on' => [['permit_root_login' => 'yes', 'password_authentication' => true, 'port' => 22], ['ssh:root_login' => 'high', 'ssh:passwords' => 'medium']],
    'keys only' => [['permit_root_login' => 'prohibit-password', 'password_authentication' => false, 'port' => 22], []],
    'no root, passwords on' => [['permit_root_login' => 'no', 'password_authentication' => true, 'port' => 2222], ['ssh:passwords' => 'medium']],
]);

it('files host findings under the site\'s server, once for sites sharing it', function () {
    $server = Server::factory()->create();
    $this->site->update(['server_id' => $server->id]);
    $neighbour = MonitoredSystem::factory()->create(['is_active' => true, 'enable_beaconx_monitoring' => true, 'isp_id' => null, 'server_id' => $server->id]);
    $exposed = ['listening_ports' => [['address' => '0.0.0.0', 'port' => 6379]], 'ssh' => ['permit_root_login' => 'yes', 'password_authentication' => false, 'port' => 22]];
    reportHostExposure($this->site, $exposed);
    reportHostExposure($neighbour, $exposed);

    $this->artisan('security:evaluate')->assertSuccessful();

    $findings = SecurityFinding::open()->where('source', 'host_exposure')->get();

    expect($findings->pluck('fingerprint')->sort()->values()->all())->toBe(['port:6379', 'ssh:root_login'])
        ->and($findings->pluck('subject_type')->unique()->all())->toBe(['server'])
        ->and($findings->pluck('subject_id')->unique()->all())->toBe([$server->id]);
});

it('finds nothing for agents older than BeaconX 9.4 or with SSH checks off', function () {
    reportHostExposure($this->site, ['debug_mode' => false, 'ssh' => null]);

    expect(hostExposureFindings())->toBe([]);
});
