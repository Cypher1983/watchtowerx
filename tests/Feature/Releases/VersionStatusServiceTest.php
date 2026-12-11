<?php

use App\Models\ProductRelease;
use App\Services\Releases\VersionStatusService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-12-11 10:00:00');

    $line = fn (string $product, string $cycle, ?string $latest, ?string $support, ?string $eol, bool $eolReached = false) => ProductRelease::factory()->create([
        'product' => $product, 'cycle' => $cycle, 'latest' => $latest,
        'support_ends_on' => $support, 'eol_on' => $eol, 'eol_reached' => $eolReached,
    ]);

    $line('php', '8.4', '8.4.28', '2026-12-31', '2028-12-31');
    $line('php', '8.2', '8.2.30', '2024-12-31', '2026-12-31');
    $line('php', '7.4', '7.4.33', '2021-11-28', '2022-11-28');
    $line('laravel', '13', '13.46.0', '2027-09-30', '2028-03-17');
    $line('laravel', '5.8', '5.8.38', null, null, eolReached: true);
    $line('beaconx', '9', '9.1.0', null, null);
    $line('beaconx', '8', '8.5.0', null, null);
});

function rateVersion(string $product, ?string $version): ?array
{
    return app(VersionStatusService::class)->rate($product, $version);
}

it('rates a version', function (string $product, string $version, string $status) {
    expect(rateVersion($product, $version)['status'])->toBe($status);
})->with([
    'newest patch' => ['php', '8.4.28', 'current'],
    'a patch behind' => ['php', '8.4.27', 'outdated'],
    'security fixes only' => ['php', '8.2.30', 'security_only'],
    'past its end-of-life date' => ['php', '7.4.33', 'eol'],
    'end of life without a date' => ['laravel', '5.8.38', 'eol'],
    'major-version line' => ['laravel', '13.45.0', 'outdated'],
    'distro suffix' => ['php', '8.4.28-1ubuntu1', 'current'],
    'newest agent' => ['beaconx', 'v9.1.0', 'current'],
    'agent on an older major' => ['beaconx', 'v8.5.0', 'outdated'],
    'unknown line' => ['php', '9.0.0', 'unknown'],
    'not a version' => ['beaconx', 'dev-main', 'unknown'],
]);

it('says what the newest version is and when support ends', function () {
    expect(rateVersion('php', '8.4.27'))->toBe([
        'status' => 'outdated',
        'latest' => '8.4.28',
        'support_ends_on' => '2026-12-31',
        'eol_on' => '2028-12-31',
        'eol_soon' => false,
    ]);
});

it('flags an end of life that is close', function () {
    expect(rateVersion('php', '8.2.30')['eol_soon'])->toBeTrue()
        ->and(rateVersion('php', '8.4.28')['eol_soon'])->toBeFalse()
        ->and(rateVersion('php', '7.4.33')['eol_soon'])->toBeFalse();
});

it('rates nothing when no version was reported', function () {
    expect(rateVersion('php', null))->toBeNull()
        ->and(rateVersion('php', ' '))->toBeNull();
});
