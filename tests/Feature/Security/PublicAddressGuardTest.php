<?php

declare(strict_types=1);

use App\Rules\PublicUrl;
use App\Services\SystemServices\PublicAddressGuard;
use Illuminate\Support\Facades\Validator;

it('allows URLs whose address is public', function (string $url) {
    expect(app(PublicAddressGuard::class)->isPublicUrl($url))->toBeTrue();
})->with([
    'public ipv4' => 'https://93.184.216.34/health',
    'public ipv6' => 'https://[2606:2800:220:1:248:1893:25c8:1946]/',
]);

it('blocks private, reserved, loopback, link-local and malformed targets', function (string $url) {
    expect(app(PublicAddressGuard::class)->isPublicUrl($url))->toBeFalse();
})->with([
    'loopback' => 'http://127.0.0.1/',
    'rfc1918 10/8' => 'http://10.0.0.5/',
    'rfc1918 192.168/16' => 'http://192.168.31.1/',
    'cloud metadata' => 'http://169.254.169.254/latest/meta-data',
    'ipv6 loopback' => 'http://[::1]/',
    'ipv6 unique local' => 'http://[fd00::1]/',
    'unspecified' => 'http://0.0.0.0/',
    'no host' => 'not a url',
    'unresolvable' => 'https://does-not-exist.invalid/',
]);

it('exposes the guard as a validation rule', function () {
    expect(Validator::make(['url' => 'http://10.0.0.5'], ['url' => new PublicUrl])->fails())->toBeTrue()
        ->and(Validator::make(['url' => 'https://93.184.216.34'], ['url' => new PublicUrl])->fails())->toBeFalse();
});

it('checks bare hosts the same way', function (string $host, bool $public) {
    expect(app(PublicAddressGuard::class)->isPublicHost($host))->toBe($public);
})->with([
    'public ipv4' => ['93.184.216.34', true],
    'public ipv6' => ['[2606:2800:220:1:248:1893:25c8:1946]', true],
    'loopback' => ['127.0.0.1', false],
    'private' => ['192.168.31.1', false],
    'empty' => ['', false],
    'unresolvable' => ['does-not-exist.invalid', false],
]);
