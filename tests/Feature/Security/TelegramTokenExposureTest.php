<?php

declare(strict_types=1);

use App\Models\TelegramConfig;
use App\Services\SystemServices\TelegramConfigService;
use App\Services\TelegramService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->token = '123456:SECRET-bot-token';
    TelegramConfig::create(['name' => 'support', 'bot_token' => $this->token, 'chat_id' => '-100', 'is_active' => true]);
    TelegramConfigService::clearCache();
});

it('keeps the bot token out of serialized configs', function () {
    expect(json_encode(TelegramConfig::first()))->not->toContain('SECRET');
});

it('keeps the bot token out of the config cache', function () {
    TelegramConfigService::all();

    expect(serialize(Cache::get('telegram_configs')))->not->toContain('SECRET')
        ->and(TelegramConfigService::getChatId('support'))->toBe('-100');
});

it('still hands the token to the sender', function () {
    expect(TelegramConfigService::getToken('support'))->toBe($this->token)
        ->and(TelegramConfigService::getToken('missing'))->toBeNull();
});

it('redacts the bot token from send errors and logs', function (string $method, array $args) {
    Log::spy();
    Http::fake(fn () => throw new ConnectionException(
        "cURL error 28: timed out for https://api.telegram.org/bot{$this->token}/sendMessage"
    ));

    $result = app(TelegramService::class)->{$method}($this->token, '-100', ...$args);

    expect($result['success'])->toBeFalse()
        ->and($result['error'])->not->toContain('SECRET')
        ->and($result['error'])->toContain('[bot-token]');
    Log::shouldNotHaveReceived('error', [Mockery::on(fn ($message) => str_contains($message, 'SECRET'))]);
})->with([
    'message' => ['sendMessage', ['hello']],
    'photo' => ['sendPhotoFile', [__FILE__]],
]);
