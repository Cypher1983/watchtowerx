<?php

declare(strict_types=1);

use App\Models\TelegramActivity;
use App\Services\SystemServices\ConfigService;
use App\Services\TelegramService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    ConfigService::set('telegram_disabled', false);
    $this->send = fn (): array => app(TelegramService::class)->sendMessage('123:token', '-100', 'Site down');
});

it('logs no activity while Telegram is disabled', function () {
    ConfigService::set('telegram_disabled', true);
    Http::fake();

    expect(($this->send)())->toMatchArray(['success' => false, 'disabled' => true]);
    Http::assertNothingSent();
    expect(TelegramActivity::count())->toBe(0);
});

it('logs activity for a message it sent', function () {
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);

    expect(($this->send)()['success'])->toBeTrue();
    expect(TelegramActivity::pluck('message_text')->all())->toBe(['Site down']);
});
