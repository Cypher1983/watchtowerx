<?php

use App\Models\ProductRelease;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('stores a release line with typed dates', function () {
    $release = ProductRelease::factory()->create(['eol_on' => '2028-12-31'])->fresh();

    expect($release->eol_on->toDateString())->toBe('2028-12-31')
        ->and($release->eol_reached)->toBeFalse()
        ->and($release->fetched_at)->not->toBeNull();
});

it('keeps one row per product and release line', function () {
    ProductRelease::factory()->create(['product' => 'php', 'cycle' => '8.4']);

    ProductRelease::factory()->create(['product' => 'php', 'cycle' => '8.4']);
})->throws(UniqueConstraintViolationException::class);
