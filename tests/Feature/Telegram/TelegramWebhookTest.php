<?php

declare(strict_types=1);

use App\Jobs\HandleTelegramUpdateJob;
use App\Models\TelegramActivity;
use App\Models\TelegramConfig;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->config = TelegramConfig::create(['name' => 'support', 'bot_token' => '123:abc', 'chat_id' => '-100', 'is_active' => true]);
});

function privateStart(string $text = '/start'): array
{
    return [
        'update_id' => 7,
        'message' => ['message_id' => 3, 'chat' => ['id' => 4242, 'type' => 'private'], 'text' => $text],
    ];
}

it('answers /start in a private chat with a link to the profile', function () {
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 9]])]);

    HandleTelegramUpdateJob::dispatchSync('support', privateStart('/start'));

    Http::assertSent(function (ClientRequest $request) {
        return str_ends_with($request->url(), '/bot123:abc/sendMessage')
            && $request['chat_id'] === '4242'
            && str_contains($request['text'], 'link this chat to your account')
            && str_contains($request['text'], route('profile.edit'));
    });
    expect(TelegramActivity::where('channel', 'support')->value('status'))->toBe(TelegramActivity::STATUS_SENT);
});

it('ignores group messages and other text', function () {
    Http::fake();

    HandleTelegramUpdateJob::dispatchSync('support', privateStart('hello'));
    HandleTelegramUpdateJob::dispatchSync('support', [
        'update_id' => 8,
        'message' => ['message_id' => 4, 'chat' => ['id' => -100, 'type' => 'group'], 'text' => '/start'],
    ]);
    HandleTelegramUpdateJob::dispatchSync('support', ['update_id' => 9, 'callback_query' => ['id' => 'x']]);

    Http::assertNothingSent();
});
