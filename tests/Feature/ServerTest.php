<?php

declare(strict_types=1);

use App\Models\Isp;
use App\Models\MonitoredSystem;
use App\Models\ProductRelease;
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

function serverForm(array $overrides = []): array
{
    return [
        'name' => 'web-01',
        'hostname' => 'web-01.example.com',
        'ip_addresses' => ['93.184.216.34'],
        'env_type' => 'Production',
        'is_active' => true,
        'cpu_cores' => 8,
        'ram_gb' => 32,
        'disk_gb' => 500,
        'os' => 'Ubuntu',
        'os_version' => '24.04',
        'web_server' => 'nginx 1.24',
        'php_version' => '8.4',
        'database' => 'MySQL 8.0',
        'monthly_cost' => '1250.50',
        'renewal_at' => '2027-03-01',
        ...$overrides,
    ];
}

it('lets viewers see servers but not create them', function () {
    $this->actingAs($this->viewer)->get(route('servers.index'))->assertOk();
    $this->actingAs($this->viewer)->post(route('servers.store'), serverForm())->assertForbidden();
});

it('creates a server with its specs, hosting and stack details', function () {
    $isp = Isp::factory()->create();

    $this->actingAs($this->manager)->post(route('servers.store'), serverForm(['isp_id' => $isp->id]))
        ->assertRedirect();

    expect(Server::where('name', 'web-01')->sole())
        ->ip_addresses->toBe(['93.184.216.34'])
        ->ram_gb->toBe(32)
        ->monthly_cost->toBe('1250.50')
        ->isp_id->toBe($isp->id)
        ->renewal_at->toDateString()->toBe('2027-03-01');
});

it('validates names, addresses and specs', function () {
    Server::factory()->create(['name' => 'web-01']);

    $this->actingAs($this->manager)->post(route('servers.store'), serverForm([
        'ip_addresses' => ['not-an-ip'], 'cpu_cores' => 0,
    ]))->assertSessionHasErrors(['name', 'ip_addresses.0', 'cpu_cores']);
});

it('names the bad IP address in its validation message', function () {
    $this->actingAs($this->manager)->post(route('servers.store'), serverForm([
        'ip_addresses' => ['93.184.216.34', 'not-an-ip'],
    ]))->assertSessionHasErrors(['ip_addresses.1' => '"not-an-ip" is not a valid IP address.']);
});

it('caps the number of IP addresses with a readable message', function () {
    $tooMany = array_map(fn (int $n): string => "203.0.113.{$n}", range(1, 11));

    $this->actingAs($this->manager)->post(route('servers.store'), serverForm([
        'ip_addresses' => $tooMany,
    ]))->assertSessionHasErrors(['ip_addresses' => 'No more than 10 IP addresses.']);
});

it('soft-deletes and restores a server without touching its systems', function () {
    $server = Server::factory()->create();
    $site = MonitoredSystem::factory()->create(['server_id' => $server->id]);

    $this->actingAs($this->manager)->delete(route('servers.destroy', $server))->assertRedirect();
    expect($server->fresh()->trashed())->toBeTrue()
        ->and($site->fresh()->server_id)->toBe($server->id);

    $this->actingAs($this->manager)->patch(route('servers.restore', $server->id))->assertRedirect();
    expect($server->fresh()->trashed())->toBeFalse();
});

it('shows the hosted systems and the stack their agents report', function () {
    $server = Server::factory()->create();
    $site = MonitoredSystem::factory()->create(['server_id' => $server->id, 'enable_beaconx_monitoring' => true, 'name' => 'Billing']);
    $site->agentSnapshots()->create([
        'hash' => str_repeat('a', 64),
        'facts' => ['runtime' => ['php' => '8.4.1', 'laravel' => '13.0.0'], 'database' => ['driver' => 'mysql'], 'beaconx_version' => 'v9.1.0'],
        'first_seen_at' => now()->subDay(), 'last_seen_at' => now()->subHour(),
    ]);
    $site->agentSnapshots()->create([
        'hash' => str_repeat('b', 64), 'facts' => ['runtime' => []],
        'first_seen_at' => now(), 'last_seen_at' => now(),
    ]);

    $this->actingAs($this->viewer)->get(route('servers.show', $server))
        ->assertInertia(fn ($page) => $page->component('Servers/Show')
            ->has('server.monitored_systems', 1)
            ->where('reportedStacks.0.system', 'Billing')
            ->where('reportedStacks.0.php', '8.4.1')
            ->where('reportedStacks.0.database', 'mysql')
            ->where('reportedStacks.0.beaconx', 'v9.1.0'));
});

it('rates the reported versions against the synced release lines', function () {
    $this->travelTo('2026-12-11 10:00:00');
    ProductRelease::factory()->create(['product' => 'php', 'cycle' => '8.4', 'latest' => '8.4.28', 'support_ends_on' => '2026-12-31', 'eol_on' => '2028-12-31']);
    ProductRelease::factory()->create(['product' => 'laravel', 'cycle' => '10', 'latest' => '10.50.5', 'support_ends_on' => '2024-08-06', 'eol_on' => '2025-02-04']);
    ProductRelease::factory()->create(['product' => 'beaconx', 'cycle' => '9', 'latest' => '9.1.0', 'support_ends_on' => null, 'eol_on' => null]);

    $server = Server::factory()->create();
    $site = MonitoredSystem::factory()->create(['server_id' => $server->id, 'enable_beaconx_monitoring' => true]);
    $site->agentSnapshots()->create([
        'hash' => str_repeat('a', 64),
        'facts' => ['runtime' => ['php' => '8.4.27', 'laravel' => '10.50.5'], 'beaconx_version' => 'v9.1.0'],
        'first_seen_at' => now(), 'last_seen_at' => now(),
    ]);

    $this->actingAs($this->viewer)->get(route('servers.show', $server))
        ->assertInertia(fn ($page) => $page
            ->where('reportedStacks.0.ratings.php.status', 'outdated')
            ->where('reportedStacks.0.ratings.php.latest', '8.4.28')
            ->where('reportedStacks.0.ratings.laravel.status', 'eol')
            ->where('reportedStacks.0.ratings.beaconx.status', 'current'));
});

it('shows what the agents report for the server fields', function () {
    $server = Server::factory()->create(['cpu_cores' => 4, 'php_version' => '8.4.27']);
    $site = MonitoredSystem::factory()->create(['server_id' => $server->id, 'is_active' => true, 'enable_beaconx_monitoring' => true]);
    $site->agentSnapshots()->create([
        'hash' => str_repeat('c', 64),
        'facts' => [
            'host' => ['cpu_cores' => 8],
            'runtime' => ['php' => '8.4.27'],
            'cache' => ['driver' => 'redis', 'server_version' => '7.2.5'],
        ],
        'first_seen_at' => now(), 'last_seen_at' => now(),
    ]);

    $this->actingAs($this->viewer)->get(route('servers.show', $server))
        ->assertInertia(fn ($page) => $page
            ->where('reportedSpecs.cpu_cores.reported', 8)
            ->where('reportedSpecs.cpu_cores.differs', true)
            ->where('reportedSpecs.php_version.differs', false)
            ->missing('reportedSpecs.database')
            ->where('reportedStacks.0.cache_version', '7.2.5')
            ->where('reportedStacks.0.ratings.cache.status', 'unknown'));
});

it('assigns a monitored site to a server', function () {
    $server = Server::factory()->create();
    $site = MonitoredSystem::factory()->create();
    $admin = tap(User::factory()->create())->assignRole('admin');

    $this->actingAs($admin)->patch(route('monitored-sites.update', $site), [
        'name' => $site->name, 'url' => $site->url, 'isp_id' => Isp::factory()->create()->id,
        'http_checks_enabled' => false, 'server_id' => $server->id,
    ])->assertSessionHasNoErrors();

    expect($site->fresh()->server_id)->toBe($server->id);
});
