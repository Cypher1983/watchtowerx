<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use App\Models\ScheduledTask;
use App\Models\SiteSecurityScan;
use App\Services\Security\Scan\TlsProbe;
use App\Services\SystemServices\PublicAddressGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;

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
