<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

it('indexes ISPs by country and active state on a fresh database', function () {
    expect(Schema::hasIndex('isps', ['country_id', 'is_active']))->toBeTrue();
});
