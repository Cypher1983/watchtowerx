<?php

use App\Models\ProductRelease;
use App\Services\Releases\ProductNames;
use App\Services\Releases\VersionStatusService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-12-11 10:00:00');

    foreach ([
        ['ubuntu', '24.04', '24.04.3', '2029-05-31', '2029-05-31'],
        ['almalinux', '8', '8.10', '2024-05-31', '2029-05-31'],
        ['centos', '7', '7.9', '2020-08-06', '2024-06-30'],
        ['mariadb', '10.6', '10.6.28', null, '2026-07-06'],
        ['mariadb', '11.4', '11.4.9', null, '2029-05-29'],
        ['mysql', '8.0', '8.0.44', '2023-04-25', '2026-04-30'],
        ['postgresql', '16', '16.11', '2028-11-09', '2028-11-09'],
        ['mssqlserver', '16.0', '16.0.4335.5 CU28+GDR', '2028-01-11', '2033-01-11'],
        ['redis', '7.2', '7.2.12', null, '2027-02-28'],
    ] as [$product, $cycle, $latest, $support, $eol]) {
        ProductRelease::factory()->create([
            'product' => $product, 'cycle' => $cycle, 'latest' => $latest,
            'support_ends_on' => $support, 'eol_on' => $eol,
        ]);
    }

    $this->versions = app(VersionStatusService::class);
});

it('knows which product a reported OS is', function (?string $name, ?string $product) {
    expect(ProductNames::forOs($name))->toBe($product);
})->with([
    ['Ubuntu', 'ubuntu'],
    ['Debian GNU/Linux', 'debian'],
    ['AlmaLinux', 'almalinux'],
    ['Rocky Linux', 'rocky-linux'],
    ['CentOS Linux', 'centos'],
    ['CentOS Stream', 'centos-stream'],
    ['Red Hat Enterprise Linux', 'rhel'],
    ['Alpine Linux', 'alpine-linux'],
    ['Amazon Linux', 'amazon-linux'],
    ['CloudLinux', null],
    ['Windows', null],
    [null, null],
]);

it('knows which product a database server is', function (?string $driver, ?string $version, ?string $product) {
    expect(ProductNames::forDatabase($driver, $version))->toBe($product);
})->with([
    ['mysql', '8.0.40', 'mysql'],
    ['mysql', '10.6.28-MariaDB-log', 'mariadb'],
    ['mariadb', '11.4.2-MariaDB', 'mariadb'],
    ['pgsql', '16.4 (Debian 16.4-1.pgdg120+1)', 'postgresql'],
    ['sqlsrv', '16.0.4135.4', 'mssqlserver'],
    ['sqlite', '3.45.1', null],
]);

it('rates the reported OS', function (string $name, string $version, string $status) {
    expect($this->versions->rateOs($name, $version)['status'])->toBe($status);
})->with([
    'an older point release' => ['Ubuntu', '24.04.1 LTS', 'outdated'],
    'minor version on a major line' => ['AlmaLinux', '8.10', 'security_only'],
    'end of life' => ['CentOS Linux', '7', 'eol'],
]);

it('rates no OS whose releases are not synced', function () {
    expect($this->versions->rateOs('CloudLinux', '8.10'))->toBeNull()
        ->and($this->versions->rateOs(null, null))->toBeNull();
});

it('rates the database server', function (string $driver, string $version, string $status, ?string $latest) {
    $rating = $this->versions->rateDatabase($driver, $version);

    expect($rating['status'])->toBe($status)
        ->and($rating['latest'])->toBe($latest);
})->with([
    'MariaDB past end of life' => ['mysql', '10.6.28-MariaDB-log', 'eol', '10.6.28'],
    'old MariaDB prefix' => ['mysql', '5.5.5-11.4.9-MariaDB', 'current', '11.4.9'],
    'MySQL past end of life' => ['mysql', '8.0.40', 'eol', '8.0.44'],
    'PostgreSQL with distro text' => ['pgsql', '16.4 (Debian 16.4-1.pgdg120+1)', 'outdated', '16.11'],
    'SQL Server build behind' => ['sqlsrv', '16.0.4135.4', 'outdated', '16.0.4335.5'],
    'SQL Server on the newest build' => ['sqlsrv', '16.0.4335.5', 'current', '16.0.4335.5'],
]);

it('rates the Redis server', function () {
    expect($this->versions->rateCache('redis', '7.2.5')['status'])->toBe('outdated')
        ->and($this->versions->rateCache('redis', '7.2.12')['status'])->toBe('current')
        ->and($this->versions->rateCache('database', null))->toBeNull();
});
