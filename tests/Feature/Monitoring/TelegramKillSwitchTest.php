<?php

declare(strict_types=1);

use App\Services\SystemServices\ConfigService;
use App\Services\TelegramService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

it('sends no photos while Telegram is disabled', function () {
    ConfigService::set('telegram_disabled', true);
    Http::fake();

    $result = app(TelegramService::class)->sendPhotoFile('123:token', '-100', __FILE__);

    expect($result['success'])->toBeFalse();
    Http::assertNothingSent();
});

it('sends photos while Telegram is enabled', function () {
    ConfigService::set('telegram_disabled', false);
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);

    expect(app(TelegramService::class)->sendPhotoFile('123:token', '-100', __FILE__)['success'])->toBeTrue();
    Http::assertSentCount(1);
});
