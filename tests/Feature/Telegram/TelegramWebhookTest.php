<?php

declare(strict_types=1);

use App\Jobs\HandleTelegramUpdateJob;
use App\Models\TelegramActivity;
use App\Models\TelegramConfig;
use App\Services\TelegramWebhookService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->config = TelegramConfig::create(['name' => 'support', 'bot_token' => '123:abc', 'chat_id' => '-100', 'is_active' => true]);
    $this->secret = app(TelegramWebhookService::class)->secretFor($this->config);
});

function postUpdate(string $secret, array $update = ['update_id' => 1], string $config = 'support')
{
    return test()->postJson(route('telegram.webhook', $config), $update, ['X-Telegram-Bot-Api-Secret-Token' => $secret]);
}

function privateStart(string $text = '/start'): array
{
    return [
        'update_id' => 7,
        'message' => ['message_id' => 3, 'chat' => ['id' => 4242, 'type' => 'private'], 'text' => $text],
    ];
}

it('derives a secret Telegram accepts and that changes with the bot token', function () {
    expect($this->secret)->toMatch('/^[A-Za-z0-9_-]{43}$/');

    $this->config->update(['bot_token' => '123:other']);

    expect(app(TelegramWebhookService::class)->secretFor($this->config->fresh()))->not->toBe($this->secret);
});

it('queues an update that carries the right secret', function () {
    Queue::fake();

    postUpdate($this->secret, privateStart())->assertOk()->assertJson(['ok' => true]);

    Queue::assertPushed(HandleTelegramUpdateJob::class, fn ($job) => $job->configName === 'support' && $job->update['update_id'] === 7);
});

it('refuses an update with a wrong or missing secret', function () {
    Queue::fake();

    postUpdate('not-the-secret')->assertForbidden();
    $this->postJson(route('telegram.webhook', 'support'), ['update_id' => 1])->assertForbidden();

    Queue::assertNothingPushed();
});

it('answers 404 for a channel that is off or unknown', function () {
    Queue::fake();
    $this->config->update(['is_active' => false]);

    postUpdate($this->secret)->assertNotFound();
    postUpdate($this->secret, config: 'nobody')->assertNotFound();

    Queue::assertNothingPushed();
});

it('starts no session: the route is outside the web group', function () {
    Queue::fake();

    postUpdate($this->secret)->assertOk()->assertCookieMissing(config('session.cookie'));
});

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
