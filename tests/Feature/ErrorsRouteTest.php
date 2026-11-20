<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

it('exposes only the error listing; the monitors are the only writers', function () {
    expect(Route::has('errors.index'))->toBeTrue();

    foreach (['create', 'store', 'show', 'edit', 'update', 'destroy'] as $action) {
        expect(Route::has("errors.{$action}"))->toBeFalse();
    }
});
