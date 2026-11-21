<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use App\Models\Server;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function hostedSite(array $attributes = []): MonitoredSystem
{
    return MonitoredSystem::factory()->create($attributes + [
        'type' => 'Website', 'is_active' => true, 'http_checks_enabled' => true,
    ]);
}

function siblingIdsOf(MonitoredSystem $site): array
{
    return MonitoredSystem::sharingServerWith($site)->pluck('id')->sort()->values()->all();
}

it('matches sites assigned to the same server, whatever their address', function () {
    $server = Server::factory()->create();
    $a = hostedSite(['server_id' => $server->id, 'resolved_ip' => '93.184.216.34']);
    $b = hostedSite(['server_id' => $server->id, 'resolved_ip' => '93.184.216.99']);
    hostedSite(['server_id' => Server::factory()->create()->id, 'resolved_ip' => '93.184.216.34']);
    hostedSite(['resolved_ip' => '93.184.216.34']);

    expect(siblingIdsOf($a))->toBe([$a->id, $b->id]);
});

it('matches unassigned sites by resolved address, leaving out sites with a server', function () {
    $a = hostedSite(['resolved_ip' => '93.184.216.34']);
    $b = hostedSite(['resolved_ip' => '93.184.216.34']);
    hostedSite(['resolved_ip' => '93.184.216.34', 'server_id' => Server::factory()->create()->id]);
    hostedSite(['resolved_ip' => '93.184.216.35']);

    expect(siblingIdsOf($a))->toBe([$a->id, $b->id]);
});

it('leaves out inactive, non-website and HTTP-unchecked sites', function () {
    $server = Server::factory()->create();
    $a = hostedSite(['server_id' => $server->id]);
    hostedSite(['server_id' => $server->id, 'is_active' => false]);
    hostedSite(['server_id' => $server->id, 'http_checks_enabled' => false]);
    hostedSite(['server_id' => $server->id, 'type' => 'Email']);

    expect(siblingIdsOf($a))->toBe([$a->id]);
});

it('matches only the site itself when it has no server or address', function () {
    $a = hostedSite(['resolved_ip' => null]);
    hostedSite(['resolved_ip' => null]);

    expect(siblingIdsOf($a))->toBe([$a->id]);
});
