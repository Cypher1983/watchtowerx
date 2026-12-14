<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use App\Models\ProductRelease;
use App\Models\SecurityFinding;
use App\Models\Server;
use App\Services\Security\FindingData;
use App\Services\Security\Sources\RuntimeVersionSource;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-12-14 10:00:00');
    $this->server = Server::factory()->create(['name' => 'web-01']);
    $this->site = MonitoredSystem::factory()->create([
        'name' => 'Portal', 'is_active' => true, 'enable_beaconx_monitoring' => true, 'server_id' => $this->server->id,
    ]);

    ProductRelease::factory()->create(['product' => 'php', 'cycle' => '8.1', 'latest' => '8.1.33', 'support_ends_on' => '2023-11-25', 'eol_on' => '2025-12-31', 'eol_reached' => true]);
    ProductRelease::factory()->create(['product' => 'php', 'cycle' => '8.3', 'latest' => '8.3.29', 'support_ends_on' => '2025-12-31', 'eol_on' => '2027-12-31']);
    ProductRelease::factory()->create(['product' => 'php', 'cycle' => '8.4', 'latest' => '8.4.27', 'support_ends_on' => '2026-12-31', 'eol_on' => '2028-12-31']);
    ProductRelease::factory()->create(['product' => 'laravel', 'cycle' => '12', 'latest' => '12.40.0', 'support_ends_on' => '2026-08-13', 'eol_on' => '2027-02-24']);
    ProductRelease::factory()->create(['product' => 'mysql', 'cycle' => '8.0', 'latest' => '8.0.44', 'support_ends_on' => '2027-04-30', 'eol_on' => '2027-04-30']);
    ProductRelease::factory()->create(['product' => 'redis', 'cycle' => '7.4', 'latest' => '7.4.6', 'support_ends_on' => '2027-11-30', 'eol_on' => '2027-11-30']);
    ProductRelease::factory()->create(['product' => 'ubuntu', 'cycle' => '20.04', 'latest' => '20.04', 'support_ends_on' => '2025-05-29', 'eol_on' => '2025-05-29', 'eol_reached' => true]);
});

function reportFacts(MonitoredSystem $site, array $facts): void
{
    $site->agentSnapshots()->create([
        'hash' => hash('sha256', json_encode($facts)), 'facts' => $facts, 'first_seen_at' => now(), 'last_seen_at' => now(),
    ]);
}

/**
 * @return array<string, FindingData>
 */
function runtimeFindings(): array
{
    return collect([...app(RuntimeVersionSource::class)->collect()])->keyBy('fingerprint')->all();
}

it('rates each reported version against its release line', function () {
    reportFacts($this->site, [
        'runtime' => ['php' => '8.1.2', 'laravel' => '12.40.0', 'os_name' => 'Ubuntu', 'os_version' => '20.04.6 LTS'],
        'database' => ['driver' => 'mysql', 'server_version' => '8.0.40'],
        'cache' => ['driver' => 'redis', 'server_version' => '7.4.6'],
    ]);

    $findings = runtimeFindings();

    expect(array_keys($findings))->toEqualCanonicalizing(['php', 'laravel', 'database', 'os'])
        ->and($findings['php']->severity)->toBe('high')
        ->and($findings['php']->title)->toBe('PHP 8.1.2 is end of life since 31 Dec 2025')
        ->and($findings['php']->subject->is($this->site))->toBeTrue()
        ->and($findings['laravel']->severity)->toBe('medium')
        ->and($findings['laravel']->title)->toBe('Laravel 12.40.0 gets security fixes only, until 24 Feb 2027')
        ->and($findings['database']->severity)->toBe('low')
        ->and($findings['database']->title)->toBe('MySQL 8.0.40 is behind 8.0.44')
        ->and($findings['os']->severity)->toBe('high')
        ->and($findings['os']->title)->toBe('Ubuntu 20.04.6 LTS is end of life since 29 May 2025')
        ->and($findings['os']->subject->is($this->server))->toBeTrue();
});

it('warns about a release line that reaches end of life within 90 days', function () {
    ProductRelease::where('product', 'mysql')->update(['eol_on' => '2027-02-01', 'support_ends_on' => '2027-02-01']);
    reportFacts($this->site, ['runtime' => ['php' => '8.4.27'], 'database' => ['driver' => 'mysql', 'server_version' => '8.0.44']]);

    $findings = runtimeFindings();

    expect(array_keys($findings))->toBe(['database'])
        ->and($findings['database']->severity)->toBe('medium')
        ->and($findings['database']->title)->toBe('MySQL 8.0.44 reaches end of life on 1 Feb 2027');
});

it('finds nothing for current versions or products without synced releases', function () {
    reportFacts($this->site, [
        'runtime' => ['php' => '8.4.27', 'os_name' => 'CloudLinux', 'os_version' => '8.10'],
        'database' => ['driver' => 'pgsql', 'server_version' => '16.4'],
    ]);

    expect(runtimeFindings())->toBe([]);
});

it('puts the OS on the site when it has no server', function () {
    $this->site->update(['server_id' => null]);
    reportFacts($this->site, ['runtime' => ['php' => '8.4.27', 'os_name' => 'Ubuntu', 'os_version' => '20.04']]);

    expect(runtimeFindings()['os']->subject->is($this->site))->toBeTrue();
});

it('records one OS finding for a server shared by two sites', function () {
    $other = MonitoredSystem::factory()->create(['is_active' => true, 'enable_beaconx_monitoring' => true, 'server_id' => $this->server->id]);
    $facts = ['runtime' => ['php' => '8.4.27', 'os_name' => 'Ubuntu', 'os_version' => '20.04']];
    reportFacts($this->site, $facts);
    reportFacts($other, $facts);

    $this->artisan('security:evaluate')->assertSuccessful();

    expect(SecurityFinding::where('source', 'runtime_version')->sole()->subject_type)->toBe('server');
});

it('skips sites that are inactive, not monitored by BeaconX, or report odd values', function () {
    $this->site->update(['enable_beaconx_monitoring' => false]);
    reportFacts($this->site, ['runtime' => ['php' => '8.1.2']]);
    $inactive = MonitoredSystem::factory()->create(['is_active' => false, 'enable_beaconx_monitoring' => true]);
    reportFacts($inactive, ['runtime' => ['php' => '8.1.2']]);
    $odd = MonitoredSystem::factory()->create(['is_active' => true, 'enable_beaconx_monitoring' => true]);
    reportFacts($odd, ['runtime' => ['php' => ['8.1.2'], 'laravel' => 12], 'database' => 'mysql']);

    expect(runtimeFindings())->toBe([]);
});
