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

