<?php

declare(strict_types=1);

use App\Models\MonitoredSystemPackage;
use App\Models\PackageAdvisory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

function packagistAdvisory(array $overrides = []): array
{
    return array_merge([
        'advisoryId' => 'PKSA-3vmw-783p-b41f',
        'packageName' => 'guzzlehttp/guzzle',
        'title' => 'Response header lines misread as separate headers',
        'link' => 'https://github.com/guzzle/guzzle/security/advisories/GHSA-q8xj-qg45-4pvq',
        'cve' => 'CVE-2026-12345',
        'affectedVersions' => '<7.17.4|>=8.0.0,<8.6.4',
        'reportedAt' => '2026-12-07 03:07:02',
        'severity' => 'low',
    ], $overrides);
}

it('stores the advisories of the installed packages', function () {
    MonitoredSystemPackage::factory()->create(['name' => 'guzzlehttp/guzzle', 'version' => '7.9.2']);
    Http::fake(['packagist.org/*' => Http::response(['advisories' => ['guzzlehttp/guzzle' => [packagistAdvisory()]]])]);

    $this->artisan('advisories:sync')->assertSuccessful();

    $advisory = PackageAdvisory::sole();

    expect($advisory->only(['advisory_id', 'package_name', 'cve', 'affected_versions', 'severity']))->toBe([
        'advisory_id' => 'PKSA-3vmw-783p-b41f',
        'package_name' => 'guzzlehttp/guzzle',
        'cve' => 'CVE-2026-12345',
        'affected_versions' => '<7.17.4|>=8.0.0,<8.6.4',
        'severity' => 'low',
    ])->and($advisory->reported_at->copy()->utc()->toDateTimeString())->toBe('2026-12-07 03:07:02');
});

it('sends only the names of installed packages, once each', function () {
    MonitoredSystemPackage::factory()->create(['name' => 'laravel/framework']);
    MonitoredSystemPackage::factory()->create(['name' => 'laravel/framework']);
    MonitoredSystemPackage::factory()->create(['name' => 'old/package', 'removed_at' => now()]);
    Http::fake(['packagist.org/*' => Http::response(['advisories' => []])]);

    $this->artisan('advisories:sync')->assertSuccessful();

    Http::assertSent(fn (Request $request) => $request->method() === 'POST'
        && $request->data() === ['packages' => ['laravel/framework']]);
});

it('asks for the packages in batches', function () {
    foreach (range(1, 150) as $i) {
        MonitoredSystemPackage::factory()->create(['name' => "vendor/package-{$i}"]);
    }
    Http::fake(['packagist.org/*' => Http::response(['advisories' => []])]);

    $this->artisan('advisories:sync')->assertSuccessful();

    Http::assertSentCount(2);
});

it('updates an advisory in place', function () {
    MonitoredSystemPackage::factory()->create(['name' => 'guzzlehttp/guzzle']);
    PackageAdvisory::factory()->create(['advisory_id' => 'PKSA-3vmw-783p-b41f', 'severity' => 'medium']);
    Http::fake(['packagist.org/*' => Http::response(['advisories' => ['guzzlehttp/guzzle' => [packagistAdvisory(['severity' => 'high'])]]])]);

    $this->artisan('advisories:sync')->assertSuccessful();

    expect(PackageAdvisory::sole()->severity)->toBe('high');
});

it('skips advisories that are incomplete or for packages not asked for', function () {
    MonitoredSystemPackage::factory()->create(['name' => 'guzzlehttp/guzzle']);
    Http::fake(['packagist.org/*' => Http::response(['advisories' => [
        'guzzlehttp/guzzle' => [
            packagistAdvisory(['advisoryId' => null]),
            packagistAdvisory(['advisoryId' => 'PKSA-b', 'affectedVersions' => '']),
            packagistAdvisory(['advisoryId' => 'PKSA-c', 'link' => 'javascript:alert(1)', 'severity' => 'urgent']),
            'not an advisory',
        ],
        'other/package' => [packagistAdvisory(['advisoryId' => 'PKSA-d'])],
    ]])]);

    $this->artisan('advisories:sync')->assertSuccessful();

    $advisory = PackageAdvisory::sole();

    expect($advisory->advisory_id)->toBe('PKSA-c')
        ->and($advisory->link)->toBeNull()
        ->and($advisory->severity)->toBeNull();
});

it('keeps the stored advisories when Packagist cannot be reached', function (mixed $response) {
    MonitoredSystemPackage::factory()->create(['name' => 'guzzlehttp/guzzle']);
    PackageAdvisory::factory()->create();
    Http::fake(['packagist.org/*' => $response]);

    $this->artisan('advisories:sync')->assertFailed();

    expect(PackageAdvisory::count())->toBe(1);
})->with([
    'server error' => fn () => Http::response('oops', 500),
    'unexpected body' => fn () => Http::response(['something' => 'else']),
    'unreachable' => fn () => Http::failedConnection(),
]);
