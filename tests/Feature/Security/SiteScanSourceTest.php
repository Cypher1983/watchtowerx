<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use App\Models\SecurityFinding;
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
        'http_status' => 200,
        'security_headers' => [
            'strict-transport-security' => 'max-age=31536000; includeSubDomains',
            'content-security-policy' => "default-src 'self'; frame-ancestors 'none'",
            'x-content-type-options' => 'nosniff',
        ],
        'version_leaks' => [],
        'cookies' => [],
        'https_redirect' => true,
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

it('rates the response headers and the http redirect', function (array $scan, string $fingerprint, string $severity, string $title) {
    siteScan($this->site, $scan);

    $findings = scanFindings();

    expect($findings)->toHaveKey($fingerprint)
        ->and($findings[$fingerprint]->severity)->toBe($severity)
        ->and($findings[$fingerprint]->title)->toBe($title);
})->with([
    'no HSTS' => [['security_headers' => ['x-content-type-options' => 'nosniff', 'x-frame-options' => 'DENY', 'content-security-policy' => "default-src 'self'"]], 'headers:hsts', 'medium', 'The site does not send Strict-Transport-Security'],
    'HSTS of zero' => [['security_headers' => ['strict-transport-security' => 'max-age=0']], 'headers:hsts', 'medium', 'The site does not send Strict-Transport-Security'],
    'short HSTS' => [['security_headers' => ['strict-transport-security' => 'max-age=604800']], 'headers:hsts', 'low', 'Strict-Transport-Security lasts only 7 days'],
    'missing headers' => [['security_headers' => ['strict-transport-security' => 'max-age=31536000']], 'headers:missing', 'low', 'The site does not send Content-Security-Policy, X-Content-Type-Options or X-Frame-Options (or a frame-ancestors policy)'],
    'version leaks' => [['version_leaks' => ['server' => 'nginx/1.18.0', 'x-powered-by' => 'PHP/8.1.2']], 'headers:version', 'low', 'Response headers give away software versions (Server: nginx/1.18.0; X-Powered-By: PHP/8.1.2)'],
    'no https redirect' => [['https_redirect' => false], 'http:redirect', 'medium', 'Plain http does not redirect to https'],
]);

it('takes X-Frame-Options instead of frame-ancestors, and no answer on port 80 as fine', function () {
    siteScan($this->site, [
        'security_headers' => [
            'strict-transport-security' => 'max-age=31536000',
            'content-security-policy' => "default-src 'self'",
            'x-content-type-options' => 'nosniff',
            'x-frame-options' => 'SAMEORIGIN',
        ],
        'https_redirect' => null,
    ]);

    expect(scanFindings())->toBe([]);
});

it('keeps header findings from the last scan whose http checks worked', function () {
    siteScan($this->site, ['scanned_at' => now()->subDay(), 'https_redirect' => false]);
    siteScan($this->site, ['scanned_at' => now()->subHour(), 'key_bits' => 1024, 'http_status' => null, 'security_headers' => null, 'https_redirect' => null, 'headers_error' => 'Operation timed out']);

    expect(array_keys(scanFindings()))->toEqualCanonicalizing(['tls:key', 'http:redirect']);
});

it('rates the cookie flags', function () {
    siteScan($this->site, ['cookies' => [
        ['name' => 'laravel_session', 'secure' => false, 'httponly' => false, 'samesite' => 'Lax'],
        ['name' => 'XSRF-TOKEN', 'secure' => false, 'httponly' => false, 'samesite' => 'Lax'],
        ['name' => 'theme', 'secure' => true, 'httponly' => false, 'samesite' => null],
    ]]);

    $findings = scanFindings();

    expect($findings['cookies:secure'])
        ->severity->toBe('medium')
        ->title->toBe('Cookies without the Secure flag: laravel_session, XSRF-TOKEN')
        ->and($findings['cookies:httponly'])
        ->severity->toBe('low')
        ->title->toBe('Session cookies scripts can read (no HttpOnly): laravel_session');
});

it('finds nothing in well-flagged cookies', function () {
    siteScan($this->site, ['cookies' => [
        ['name' => 'laravel_session', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax'],
        ['name' => 'XSRF-TOKEN', 'secure' => true, 'httponly' => false, 'samesite' => 'Lax'],
    ]]);

    expect(scanFindings())->toBe([]);
});

it('opens the findings through security:evaluate and resolves them once fixed', function () {
    siteScan($this->site, ['scanned_at' => now()->subDay(), 'key_bits' => 1024, 'https_redirect' => false]);

    $this->artisan('security:evaluate')->assertSuccessful();

    expect(SecurityFinding::open()->where('source', 'site_scan')->orderBy('fingerprint')->pluck('severity', 'fingerprint')->all())
        ->toBe(['http:redirect' => 'medium', 'tls:key' => 'high']);

    siteScan($this->site);
    $this->artisan('security:evaluate')->assertSuccessful();

    expect(SecurityFinding::open()->where('source', 'site_scan')->count())->toBe(0);
});
