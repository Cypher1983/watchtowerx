<?php

declare(strict_types=1);

use App\Services\SystemServices\ConfigService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('exposes the global beacon silence threshold saved in settings', function () {
    ConfigService::set('beacon_silence_threshold_minutes', 12);

    expect(app_config('beacon_silence_threshold_minutes', 5))->toBe(12);
});

it('saves several settings in one write', function () {
    expect(ConfigService::setMany([
        'url_monitor_timeout_seconds' => 20,
        'beacon_silence_threshold_minutes' => 9,
    ]))->toBeTrue()
        ->and(app_config('url_monitor_timeout_seconds'))->toBe(20)
        ->and(app_config('beacon_silence_threshold_minutes'))->toBe(9);
});

it('saves none of the settings when one of them is unknown', function () {
    ConfigService::set('url_monitor_timeout_seconds', 15);

    expect(ConfigService::setMany([
        'url_monitor_timeout_seconds' => 20,
        'not_a_setting' => true,
    ]))->toBeFalse()
        ->and(app_config('url_monitor_timeout_seconds'))->toBe(15);
});
