<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use App\Models\ScheduledTask;
use App\Models\SiteSecurityScan;
use App\Services\Security\Scan\TlsProbe;
use App\Services\SystemServices\PublicAddressGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-12-17 06:45:00');
    $this->addresses = ['203.0.113.10'];
    $this->mock(PublicAddressGuard::class, fn ($mock) => $mock->shouldReceive('publicAddressesOfUrl')->andReturnUsing(fn () => $this->addresses));
    $this->probeResult = [
        'protocol' => 'TLSv1.3', 'cipher' => 'TLS_AES_256_GCM_SHA384', 'cipher_bits' => 256,
        'key_type' => 'EC', 'key_bits' => 256, 'chain_valid' => true, 'chain_error' => null, 'legacy_protocols' => [],
    ];
    $this->probeCalls = [];
    $this->mock(TlsProbe::class, fn ($mock) => $mock->shouldReceive('probe')->andReturnUsing(function (string $host, string $address, int $port) {
        $this->probeCalls[] = [$host, $address, $port];

        if ($this->probeResult instanceof Throwable) {
            throw $this->probeResult;
        }

        return $this->probeResult;
    }));
    $this->httpsHeaders = ['Strict-Transport-Security' => 'max-age=31536000', 'Server' => 'nginx'];
    $this->httpResponse = Http::response('', 301, ['Location' => 'https://portal.example.com/login']);
    Http::fake([
        'https://*' => fn () => Http::response('<html></html>', 200, $this->httpsHeaders),
        'http://*' => fn () => $this->httpResponse,
    ]);
});

function scanSite(array $attributes = []): MonitoredSystem
{
    return MonitoredSystem::factory()->create(array_merge(['url' => 'https://portal.example.com/login', 'is_active' => true, 'isp_id' => null], $attributes));
}

it('keeps what each active https site negotiates as a scan', function () {
    $site = scanSite();
    $this->probeResult = array_merge($this->probeResult, [
        'protocol' => 'TLSv1.2', 'cipher' => 'ECDHE-RSA-AES128-GCM-SHA256', 'cipher_bits' => 128, 'key_type' => 'RSA', 'key_bits' => 2048,
        'chain_valid' => false, 'chain_error' => 'certificate verify failed', 'legacy_protocols' => ['TLSv1.0', 'TLSv1.1'],
    ]);

    $this->artisan('security:scan')->expectsOutputToContain('1 sites scanned, 0 could not be reached')->assertSuccessful();

    expect($this->probeCalls)->toBe([['portal.example.com', '203.0.113.10', 443]])
        ->and(SiteSecurityScan::sole())
        ->monitored_system_id->toBe($site->id)
        ->scanned_at->toDateTimeString()->toBe('2026-12-17 06:45:00')
        ->host->toBe('portal.example.com')
        ->address->toBe('203.0.113.10')
        ->tls_protocol->toBe('TLSv1.2')
        ->tls_cipher->toBe('ECDHE-RSA-AES128-GCM-SHA256')
        ->cipher_bits->toBe(128)
        ->key_type->toBe('RSA')
        ->key_bits->toBe(2048)
        ->chain_valid->toBeFalse()
        ->chain_error->toBe('certificate verify failed')
        ->legacy_protocols->toBe(['TLSv1.0', 'TLSv1.1'])
        ->error->toBeNull();
});

it('scans the port the URL names', function () {
    scanSite(['url' => 'https://portal.example.com:8443/']);

    $this->artisan('security:scan');

    expect($this->probeCalls)->toBe([['portal.example.com', '203.0.113.10', 8443]]);
});

it('skips sites that are paused or not on https', function () {
    scanSite(['is_active' => false]);
    scanSite(['url' => 'http://plain.example.com']);

    $this->artisan('security:scan')->expectsOutputToContain('0 sites scanned');

    expect($this->probeCalls)->toBe([])->and(SiteSecurityScan::count())->toBe(0);
});

it('never connects to a host that does not resolve to a public address', function () {
    scanSite();
    $this->addresses = [];

    $this->artisan('security:scan')->expectsOutputToContain('1 sites scanned, 1 could not be reached');

    expect($this->probeCalls)->toBe([])
        ->and(SiteSecurityScan::sole())
        ->error->toBe('The host does not resolve to a public address')
        ->address->toBeNull();
});

it('keeps a scan that could not connect, with the reason', function () {
    scanSite();
    $this->probeResult = new RuntimeException('Connection refused');

    $this->artisan('security:scan')->expectsOutputToContain('1 could not be reached');

    expect(SiteSecurityScan::sole())->error->toBe('Connection refused')->tls_protocol->toBeNull();
});

it('keeps every scan as history, and counts it against deleting the site', function () {
    $site = scanSite();

    $this->artisan('security:scan');
    $this->travel(1)->day();
    $this->artisan('security:scan');

    expect($site->securityScans()->count())->toBe(2)
        ->and($site->historyCounts())->toHaveKey('security scans', 2);
});

it('runs daily at 06:45 as an allowed scheduled task', function () {
    expect(ScheduledTask::isAllowedCommand('security:scan'))->toBeTrue()
        ->and(ScheduledTask::where('command', 'security:scan')->sole())
        ->cron_expression->toBe('45 6 * * *')
        ->is_enabled->toBeTrue();
});

it('keeps the security headers, version leaks and cookie flags of the https response', function () {
    scanSite();
    $this->httpsHeaders = [
        'Strict-Transport-Security' => 'max-age=31536000; includeSubDomains',
        'X-Content-Type-Options' => 'nosniff',
        'Server' => 'Apache/2.4.41 (Ubuntu)',
        'X-Powered-By' => 'PHP/8.1.2',
        'Set-Cookie' => ['laravel_session=abc; path=/; secure; httponly; samesite=lax', 'XSRF-TOKEN=def; path=/'],
    ];

    $this->artisan('security:scan');

    expect(SiteSecurityScan::sole())
        ->http_status->toBe(200)
        ->security_headers->toEqual(['strict-transport-security' => 'max-age=31536000; includeSubDomains', 'x-content-type-options' => 'nosniff'])
        ->version_leaks->toEqual(['server' => 'Apache/2.4.41 (Ubuntu)', 'x-powered-by' => 'PHP/8.1.2'])
        ->cookies->toBe([
            ['name' => 'laravel_session', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax'],
            ['name' => 'XSRF-TOKEN', 'secure' => false, 'httponly' => false, 'samesite' => null],
        ])
        ->headers_error->toBeNull();
});

it('does not count a server name without a version as a leak', function () {
    scanSite();
    $this->httpsHeaders = ['Server' => 'BunnyCDN-JH1-1032', 'X-Powered-By' => 'Express'];

    $this->artisan('security:scan');

    expect(SiteSecurityScan::sole()->version_leaks)->toBe([]);
});

it('asks the same URL over https and plain http, without following redirects', function () {
    scanSite(['url' => 'https://portal.example.com/login?next=1']);

    $this->artisan('security:scan');

    $urls = Http::recorded()->map(fn ($pair) => $pair[0]->url())->all();
    expect($urls)->toBe(['https://portal.example.com/login?next=1', 'http://portal.example.com/login?next=1']);
    Http::assertSent(fn (ClientRequest $request) => $request->header('User-Agent')[0] === 'WatchTowerX security scan');
});

it('records whether plain http redirects to https', function ($response, ?bool $expected) {
    scanSite();
    $this->httpResponse = $response;

    $this->artisan('security:scan');

    expect(SiteSecurityScan::sole()->https_redirect)->toBe($expected);
})->with([
    'redirect to https' => [fn () => Http::response('', 301, ['Location' => 'https://portal.example.com/login']), true],
    'served over http' => [fn () => Http::response('ok', 200), false],
    'redirect to http' => [fn () => Http::response('', 302, ['Location' => 'http://portal.example.com/home']), false],
    'no plain http' => [fn () => throw new ConnectionException('Connection refused'), null],
]);

it('keeps the TLS results when the https request fails', function () {
    scanSite();
    Http::fake(['*' => fn () => throw new ConnectionException('Operation timed out')]);

    $this->artisan('security:scan')->expectsOutputToContain('0 could not be reached');

    expect(SiteSecurityScan::sole())
        ->tls_protocol->toBe('TLSv1.3')
        ->headers_error->toBe('Operation timed out')
        ->http_status->toBeNull();
});

it('skips the http checks when TLS could not connect', function () {
    scanSite();
    $this->probeResult = new RuntimeException('Connection refused');

    $this->artisan('security:scan');

    Http::assertNothingSent();
});
