<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use App\Models\SiteSecurityScan;
use App\Services\Security\FindingData;
use App\Services\Security\Sources\SiteScanSource;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-12-17 10:00:00');
    $this->site = MonitoredSystem::factory()->create(['url' => 'https://portal.example.com/login', 'is_active' => true, 'isp_id' => null]);
});

/**
 * A scan of the site with nothing wrong, changed by $attributes.
 *
 * @param  array<string, mixed>  $attributes
 */
function siteScan(MonitoredSystem $site, array $attributes = []): SiteSecurityScan
{
    return SiteSecurityScan::create(array_merge([
        'monitored_system_id' => $site->id,
        'scanned_at' => now()->subHours(3),
        'host' => 'portal.example.com',
        'address' => '93.184.216.34',
        'tls_protocol' => 'TLSv1.3',
        'tls_cipher' => 'TLS_AES_256_GCM_SHA384',
        'cipher_bits' => 256,
        'key_type' => 'RSA',
        'key_bits' => 2048,
        'chain_valid' => true,
        'legacy_protocols' => [],
    ], $attributes));
}

/**
 * @return array<string, FindingData> fingerprint => finding
 */
function scanFindings(): array
{
    return collect([...app(SiteScanSource::class)->collect()])->keyBy('fingerprint')->all();
}

it('finds nothing on a site with a sound scan', function () {
    siteScan($this->site);

    expect(scanFindings())->toBe([]);
});

it('rates the TLS setup', function (array $scan, string $fingerprint, string $severity, string $title) {
    siteScan($this->site, $scan);

    $findings = scanFindings();

    expect($findings)->toHaveKey($fingerprint)
        ->and($findings[$fingerprint]->severity)->toBe($severity)
        ->and($findings[$fingerprint]->title)->toBe($title)
        ->and($findings[$fingerprint]->subject->is($this->site))->toBeTrue();
})->with([
    'legacy protocols still accepted' => [['legacy_protocols' => ['TLSv1.0', 'TLSv1.1']], 'tls:legacy', 'low', 'The site still accepts TLS 1.0 and TLS 1.1'],
    'nothing newer than TLS 1.0' => [['tls_protocol' => 'TLSv1', 'legacy_protocols' => ['TLSv1.0']], 'tls:protocol', 'high', 'The site supports nothing newer than TLS 1.0'],
    'chain does not verify' => [['chain_valid' => false, 'chain_error' => 'unable to get local issuer certificate'], 'tls:chain', 'high', 'The certificate does not verify: unable to get local issuer certificate'],
    'weak RSA key' => [['key_bits' => 1024], 'tls:key', 'high', 'The certificate has a weak 1024-bit RSA key'],
    'weak EC key' => [['key_type' => 'EC', 'key_bits' => 224], 'tls:key', 'high', 'The certificate has a weak 224-bit EC key'],
    'weak cipher' => [['tls_cipher' => 'DES-CBC3-SHA', 'cipher_bits' => 112], 'tls:cipher', 'medium', 'The site prefers a weak 112-bit cipher (DES-CBC3-SHA)'],
]);

it('reports an outdated protocol once, not also as legacy', function () {
    siteScan($this->site, ['tls_protocol' => 'TLSv1.1', 'legacy_protocols' => ['TLSv1.0', 'TLSv1.1']]);

    expect(array_keys(scanFindings()))->toBe(['tls:protocol']);
});

it('uses the newest scan that connected, and keeps its findings through a failed scan', function () {
    siteScan($this->site, ['scanned_at' => now()->subDays(2), 'key_bits' => 1024]);
    siteScan($this->site, ['scanned_at' => now()->subDay(), 'legacy_protocols' => ['TLSv1.1']]);
    siteScan($this->site, ['scanned_at' => now()->subHour(), 'tls_protocol' => null, 'error' => 'Connection timed out']);

    expect(array_keys(scanFindings()))->toBe(['tls:legacy']);
});

it('ignores stale scans, inactive sites, sites no longer on https and scans of another host', function () {
    siteScan($this->site, ['scanned_at' => now()->subDays(4), 'key_bits' => 1024]);

    $inactive = MonitoredSystem::factory()->create(['url' => 'https://portal.example.com/', 'is_active' => false, 'isp_id' => null]);
    siteScan($inactive, ['key_bits' => 1024]);

    $plain = MonitoredSystem::factory()->create(['url' => 'http://portal.example.com/', 'is_active' => true, 'isp_id' => null]);
    siteScan($plain, ['key_bits' => 1024]);

    $moved = MonitoredSystem::factory()->create(['url' => 'https://new.example.com/', 'is_active' => true, 'isp_id' => null]);
    siteScan($moved, ['key_bits' => 1024]);

    expect(scanFindings())->toBe([]);
});
