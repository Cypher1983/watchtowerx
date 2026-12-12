<?php

declare(strict_types=1);

use App\Models\TelegramActivity;
use App\Services\SystemServices\ConfigService;
use App\Services\TelegramService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

uses(RefreshDatabase::class);

beforeEach(function () {
    ConfigService::set('telegram_disabled', false);
    $this->send = fn (): array => app(TelegramService::class)->sendMessage('123:token', '-100', 'Site down');
});

it('logs a message as held, not sent, while Telegram is disabled', function () {
    ConfigService::set('telegram_disabled', true);
    Http::fake();

    expect(($this->send)())->toMatchArray(['success' => false, 'disabled' => true]);
    Http::assertNothingSent();
    expect(TelegramActivity::pluck('status')->all())->toBe([TelegramActivity::STATUS_HELD]);
});

it('logs activity for a message it sent', function () {
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);

    expect(($this->send)()['success'])->toBeTrue();
    expect(TelegramActivity::pluck('message_text')->all())->toBe(['Site down']);
});

it('retries a server error and sends once it recovers', function () {
    Sleep::fake();
    Http::fake(['api.telegram.org/*' => Http::sequence()
        ->push(['ok' => false], 502)
        ->push(['ok' => true])]);

    expect(($this->send)()['success'])->toBeTrue();
    Http::assertSentCount(2);
    Sleep::assertSleptTimes(1);
    expect(TelegramActivity::count())->toBe(1);
});

it('retries a dropped connection', function () {
    Sleep::fake();
    Http::fake(['api.telegram.org/*' => Http::sequence()
        ->pushFailedConnection()
        ->push(['ok' => true])]);

    expect(($this->send)()['success'])->toBeTrue();
    Http::assertSentCount(2);
});

it('gives up after two retries', function () {
    Sleep::fake();
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => false], 503)]);

    expect(($this->send)()['success'])->toBeFalse();
    Http::assertSentCount(3);
    expect(TelegramActivity::pluck('status')->all())->toBe([TelegramActivity::STATUS_FAILED]);
});

it('waits as long as a rate limit asks before retrying', function () {
    Sleep::fake();
    Http::fake(['api.telegram.org/*' => Http::sequence()
        ->push(['ok' => false, 'error_code' => 429, 'parameters' => ['retry_after' => 3]], 429)
        ->push(['ok' => true])]);

    expect(($this->send)()['success'])->toBeTrue();
    Sleep::assertSequence([Sleep::for(3000)->milliseconds()]);
});

it('does not hold the worker for a long rate limit', function () {
    Sleep::fake();
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => false, 'parameters' => ['retry_after' => 120]], 429)]);

    expect(($this->send)()['success'])->toBeFalse();
    Http::assertSentCount(1);
    Sleep::assertNeverSlept();
});

it('does not retry a message Telegram rejects', function () {
    Sleep::fake();
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => false, 'description' => "can't parse entities"], 400)]);

    expect(($this->send)()['success'])->toBeFalse();
    Http::assertSentCount(1);
    Sleep::assertNeverSlept();
});
