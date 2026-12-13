<?php

declare(strict_types=1);

use App\Jobs\HandleTelegramUpdateJob;
use App\Models\TelegramConfig;
use App\Models\User;
use App\Services\TelegramLinkService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->bot = TelegramConfig::create([
        'name' => 'support', 'bot_token' => '123:abc', 'chat_id' => '-100',
        'is_active' => true, 'webhook_connected_at' => now(),
    ]);
    $this->user = User::factory()->create(['name' => 'Ann Smith']);

    Http::fake([
        'api.telegram.org/bot123:abc/getMe' => Http::response(['ok' => true, 'result' => ['username' => 'WatchBot']]),
        'api.telegram.org/bot456:def/getMe' => Http::response(['ok' => true, 'result' => ['username' => 'OpsBot']]),
        'api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 5]]),
    ]);
});

function linkUrlFor(User $user): string
{
    return app(TelegramLinkService::class)->startUrl($user);
}

function pressStart(string $text, int $fromId = 777, ?string $username = 'ann_s'): void
{
    HandleTelegramUpdateJob::dispatchSync('support', [
        'update_id' => 1,
        'message' => [
            'message_id' => 2,
            'chat' => ['id' => $fromId, 'type' => 'private'],
            'from' => array_filter(['id' => $fromId, 'username' => $username]),
            'text' => $text,
        ],
    ]);
}

function startToken(string $url): string
{
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

    return $query['start'];
}

it('hands out a t.me link to the connected bot with a one-time token', function () {
    $url = linkUrlFor($this->user);

    expect($url)->toMatch('#^https://t\.me/WatchBot\?start=[A-Za-z0-9]{32}$#');
});

it('links the Telegram account when Start is pressed with the token', function () {
    pressStart('/start '.startToken(linkUrlFor($this->user)));

    $this->user->refresh();
    expect($this->user->telegram_user_id)->toBe(777)
        ->and($this->user->telegram_username)->toBe('ann_s')
        ->and($this->user->telegram_linked_at)->not->toBeNull();

    Http::assertSent(fn (ClientRequest $request) => str_ends_with($request->url(), '/sendMessage')
        && ($request['chat_id'] ?? null) === '777'
        && str_contains($request['text'], 'now linked to *Ann Smith*'));
});

it('uses a token once', function () {
    $token = startToken(linkUrlFor($this->user));
    pressStart('/start '.$token);
    pressStart('/start '.$token, 888);

    expect(User::where('telegram_user_id', 888)->exists())->toBeFalse();
    Http::assertSent(fn (ClientRequest $request) => ($request['chat_id'] ?? null) === '888'
        && str_contains($request['text'], 'expired or was already used'));
});

it('rejects a made-up token', function () {
    pressStart('/start madeUpToken123');

    expect(User::whereNotNull('telegram_user_id')->exists())->toBeFalse();
    Http::assertSent(fn (ClientRequest $request) => str_contains($request['text'] ?? '', 'expired or was already used'));
});

it('moves a Telegram account to the user who linked it last', function () {
    pressStart('/start '.startToken(linkUrlFor($this->user)));
    $bob = User::factory()->create();
    pressStart('/start '.startToken(linkUrlFor($bob)));

    expect($this->user->fresh()->telegram_user_id)->toBeNull()
        ->and($bob->fresh()->telegram_user_id)->toBe(777);
});

it('does not link a user who was deactivated meanwhile', function () {
    $token = startToken(linkUrlFor($this->user));
    $this->user->update(['is_active' => false]);

    pressStart('/start '.$token);

    expect($this->user->fresh()->telegram_user_id)->toBeNull();
});

it('uses the active channel connected last', function () {
    TelegramConfig::create([
        'name' => 'ops', 'bot_token' => '456:def', 'chat_id' => '-200',
        'is_active' => true, 'webhook_connected_at' => now()->addMinute(),
    ]);

    expect(linkUrlFor($this->user))->toStartWith('https://t.me/OpsBot?start=');
});
