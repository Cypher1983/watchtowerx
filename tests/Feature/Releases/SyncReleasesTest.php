<?php

use App\Models\ProductRelease;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

function endOfLifeCycles(): array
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
    ];
}

it('stores the PHP and Laravel release lines from endoflife.date', function () {
    Http::fake(endOfLifeCycles());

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
    Http::fake(endOfLifeCycles());

    $this->artisan('releases:sync')->assertSuccessful();

    expect(ProductRelease::where('product', 'php')->where('cycle', '8.4')->sole()->latest)->toBe('8.4.27');
});

it('keeps the stored lines of a product it cannot fetch', function () {
    ProductRelease::factory()->create(['product' => 'php', 'cycle' => '8.4', 'latest' => '8.4.20']);
    Http::fake([
        'endoflife.date/api/php.json' => Http::response('Bad gateway', 502),
        'endoflife.date/api/laravel.json' => endOfLifeCycles()['endoflife.date/api/laravel.json'],
    ]);

    $this->artisan('releases:sync')->assertFailed();

    expect(ProductRelease::where('product', 'php')->sole()->latest)->toBe('8.4.20')
        ->and(ProductRelease::where('product', 'laravel')->count())->toBe(2);
});

it('sends nothing but the product name', function () {
    Http::fake(endOfLifeCycles());

    $this->artisan('releases:sync');

    Http::assertSent(fn ($request) => $request->method() === 'GET'
        && in_array($request->url(), ['https://endoflife.date/api/php.json', 'https://endoflife.date/api/laravel.json'], true));
});
