<?php

use App\Models\MonitoredSystem;
use App\Models\ProductRelease;
use App\Models\Server;
use App\Services\ServerSpecService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function siteReporting(Server $server, array $facts, array $site = [], ?string $seenAt = null): MonitoredSystem
{
    $system = MonitoredSystem::factory()->create(['server_id' => $server->id, 'is_active' => true, 'enable_beaconx_monitoring' => true, ...$site]);
    $system->agentSnapshots()->create([
        'hash' => hash('sha256', json_encode($facts).$system->id),
        'facts' => $facts,
        'first_seen_at' => $seenAt ?? now(), 'last_seen_at' => $seenAt ?? now(),
    ]);

    return $system;
}

function almaFacts(array $overrides = []): array
{
    return array_replace_recursive([
        'host' => ['cpu_cores' => 8, 'ram_total_mb' => 15731, 'disk_total_gb' => 157.4],
        'runtime' => ['php' => '8.4.27', 'os_name' => 'AlmaLinux', 'os_version' => '8.10'],
        'database' => ['driver' => 'mysql', 'server_version' => '10.6.28-MariaDB-log'],
    ], $overrides);
}

it('turns what the agents report into server field values', function () {
    $server = Server::factory()->create(['cpu_cores' => 8, 'ram_gb' => null, 'os' => 'CentOS']);
    siteReporting($server, almaFacts());

    $specs = app(ServerSpecService::class)->reportedSpecs($server);

    expect(array_map(fn ($spec) => $spec['reported'], $specs))->toBe([
        'cpu_cores' => 8,
        'ram_gb' => 16,
        'disk_gb' => 157,
        'os' => 'AlmaLinux',
        'os_version' => '8.10',
        'php_version' => '8.4.27',
        'database' => 'MariaDB 10.6.28',
    ])
        ->and($specs['cpu_cores']['differs'])->toBeFalse()
        ->and($specs['ram_gb']['differs'])->toBeTrue()
        ->and($specs['os']['differs'])->toBeTrue();
});

it('names the database product and version', function (string $driver, string $version, ?string $expected) {
    $server = Server::factory()->create();
    siteReporting($server, ['runtime' => ['php' => '8.4.1'], 'database' => ['driver' => $driver, 'server_version' => $version]]);

    expect(app(ServerSpecService::class)->reportedSpecs($server)['database']['reported'] ?? null)->toBe($expected);
})->with([
    'MySQL' => ['mysql', '8.0.40', 'MySQL 8.0.40'],
    'old MariaDB prefix' => ['mysql', '5.5.5-10.6.28-MariaDB', 'MariaDB 10.6.28'],
    'mariadb driver' => ['mariadb', '11.4.2-MariaDB-ubu2404', 'MariaDB 11.4.2'],
    'PostgreSQL' => ['pgsql', '16.4 (Debian 16.4-1.pgdg120+1)', 'PostgreSQL 16.4'],
    'SQL Server' => ['sqlsrv', '16.0.4135.4', 'SQL Server 16.0.4135.4'],
    'unreadable' => ['mysql', 'unknown', null],
]);

it('suggests nothing for a field the sites disagree on, but lists their values', function () {
    $server = Server::factory()->create();
    siteReporting($server, almaFacts());
    siteReporting($server, almaFacts(['runtime' => ['php' => '8.2.35']]));

    $php = app(ServerSpecService::class)->reportedSpecs($server)['php_version'];

    expect($php['reported'])->toBeNull()
        ->and($php['values'])->toBe(['8.4.27', '8.2.35'])
        ->and($php['differs'])->toBeFalse();
});

it('ignores stale reports, inactive sites and sites without BeaconX', function () {
    $server = Server::factory()->create();
    siteReporting($server, almaFacts(), seenAt: now()->subDays(8)->toDateTimeString());
    siteReporting($server, almaFacts(['host' => ['cpu_cores' => 2]]), ['is_active' => false]);
    siteReporting($server, almaFacts(['host' => ['cpu_cores' => 4]]), ['enable_beaconx_monitoring' => false]);

    expect(app(ServerSpecService::class)->reportedSpecs($server))->toBe([]);
});

it('leaves out fields no agent reports', function () {
    $server = Server::factory()->create();
    siteReporting($server, ['runtime' => ['php' => '8.4.1', 'laravel' => '13.0.0']]);

    expect(array_keys(app(ServerSpecService::class)->reportedSpecs($server)))->toBe(['php_version']);
});

it('rates the agreed OS version and database server', function () {
    $this->travelTo('2026-12-11 10:00:00');
    ProductRelease::factory()->create(['product' => 'almalinux', 'cycle' => '8', 'latest' => '8.10', 'support_ends_on' => '2024-05-31', 'eol_on' => '2029-05-31']);
    ProductRelease::factory()->create(['product' => 'mariadb', 'cycle' => '10.6', 'latest' => '10.6.28', 'support_ends_on' => null, 'eol_on' => '2026-07-06']);
    $server = Server::factory()->create();
    siteReporting($server, almaFacts());

    $specs = app(ServerSpecService::class)->reportedSpecs($server);

    expect($specs['os_version']['rating']['status'])->toBe('security_only')
        ->and($specs['database']['rating']['status'])->toBe('eol')
        ->and($specs['cpu_cores']['rating'])->toBeNull();
});

it('rates nothing the sites disagree on', function () {
    ProductRelease::factory()->create(['product' => 'mariadb', 'cycle' => '10.6', 'latest' => '10.6.28']);
    $server = Server::factory()->create();
    siteReporting($server, almaFacts());
    siteReporting($server, almaFacts(['database' => ['server_version' => '10.6.20-MariaDB']]));

    expect(app(ServerSpecService::class)->reportedSpecs($server)['database']['rating'])->toBeNull();
});
