<?php

use App\Models\ProductRelease;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

function releaseSources(): array
{
    return [
        'endoflife.date/api/php.json' => Http::response([
            ['cycle' => '8.4', 'support' => '2026-12-31', 'eol' => '2028-12-31', 'latest' => '8.4.27'],
            ['cycle' => '7.4', 'support' => '2021-11-28', 'eol' => '2022-11-28', 'latest' => '7.4.33'],
        ]),
        'endoflife.date/api/laravel.json' => Http::response([
            ['cycle' => '12', 'support' => '2026-08-13', 'eol' => '2027-02-24', 'latest' => '12.75.0'],
            ['cycle' => 4, 'support' => true, 'eol' => true, 'latest' => '4.2.22'],
            ['cycle' => '', 'latest' => '0.0.1'],
            'not a cycle',
        ]),
        'api.github.com/repos/Cypher1983/beaconx/tags*' => Http::response([
            ['name' => 'v9.0.0'], ['name' => 'v9.1.0'], ['name' => 'v8.5.0'], ['name' => 'v8.10.1'],
            ['name' => 'v10.0.0-beta.1'], ['name' => 'nightly'], ['no' => 'name'],
        ]),
    ];
}

it('stores the PHP and Laravel release lines from endoflife.date', function () {
    Http::fake(releaseSources());

    $this->artisan('releases:sync')->assertSuccessful();

    $php = ProductRelease::where('product', 'php')->where('cycle', '8.4')->sole();
    $oldLaravel = ProductRelease::where('product', 'laravel')->where('cycle', '4')->sole();

    expect($php->latest)->toBe('8.4.27')
        ->and($php->support_ends_on->toDateString())->toBe('2026-12-31')
        ->and($php->eol_on->toDateString())->toBe('2028-12-31')
        ->and($php->eol_reached)->toBeFalse()
        ->and($oldLaravel->eol_on)->toBeNull()
        ->and($oldLaravel->support_ends_on)->toBeNull()
        ->and($oldLaravel->eol_reached)->toBeTrue()
        ->and(ProductRelease::where('product', 'laravel')->count())->toBe(2);
});

it('updates release lines in place', function () {
    ProductRelease::factory()->create(['product' => 'php', 'cycle' => '8.4', 'latest' => '8.4.20']);
    Http::fake(releaseSources());

    $this->artisan('releases:sync')->assertSuccessful();

    expect(ProductRelease::where('product', 'php')->where('cycle', '8.4')->sole()->latest)->toBe('8.4.27');
});

it('keeps the stored lines of a product it cannot fetch', function () {
    ProductRelease::factory()->create(['product' => 'php', 'cycle' => '8.4', 'latest' => '8.4.20']);
    Http::fake([
        'endoflife.date/api/php.json' => Http::response('Bad gateway', 502),
        'endoflife.date/api/laravel.json' => releaseSources()['endoflife.date/api/laravel.json'],
        'api.github.com/*' => releaseSources()['api.github.com/repos/Cypher1983/beaconx/tags*'],
    ]);

    $this->artisan('releases:sync')->assertFailed();

    expect(ProductRelease::where('product', 'php')->sole()->latest)->toBe('8.4.20')
        ->and(ProductRelease::where('product', 'laravel')->count())->toBe(2);
});

it('sends nothing but plain GETs for the products', function () {
    Http::fake(releaseSources());

    $this->artisan('releases:sync');

    $requests = Http::recorded()->map(fn ($pair) => $pair[0]->method().' '.$pair[0]->url())->sort()->values()->all();

    expect($requests)->toBe([
        'GET https://api.github.com/repos/Cypher1983/beaconx/tags?per_page=100',
        'GET https://endoflife.date/api/laravel.json',
        'GET https://endoflife.date/api/php.json',
    ]);
});

it('keeps the newest BeaconX release of each major version', function () {
    Http::fake(releaseSources());

    $this->artisan('releases:sync')->assertSuccessful();

    expect(ProductRelease::where('product', 'beaconx')->orderBy('cycle')->pluck('latest', 'cycle')->all())
        ->toBe(['8' => '8.10.1', '9' => '9.1.0']);
});

it('keeps the stored BeaconX lines when GitHub fails', function () {
    ProductRelease::factory()->create(['product' => 'beaconx', 'cycle' => '9', 'latest' => '9.0.0']);
    Http::fake([
        'endoflife.date/*' => Http::response([]),
        'api.github.com/*' => Http::response(['message' => 'API rate limit exceeded'], 403),
    ]);

    $this->artisan('releases:sync')->assertFailed();

    expect(ProductRelease::where('product', 'beaconx')->sole()->latest)->toBe('9.0.0');
});
