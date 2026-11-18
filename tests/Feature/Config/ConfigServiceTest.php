<?php

declare(strict_types=1);

use App\Services\SystemServices\ConfigService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('exposes the global beacon silence threshold saved in settings', function () {
    ConfigService::set('beacon_silence_threshold_minutes', 12);

    expect(app_config('beacon_silence_threshold_minutes', 5))->toBe(12);
});
