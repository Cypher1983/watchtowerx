<?php

declare(strict_types=1);

use App\Models\TelegramActivity;
use App\Models\TelegramConfig;
use App\Services\SystemServices\ConfigService;
use App\Services\TelegramService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

uses(RefreshDatabase::class);

beforeEach(function () {
    ConfigService::set('telegram_disabled', false);
    TelegramConfig::create(['name' => 'ops', 'bot_token' => '123:secret-token', 'chat_id' => '-100', 'is_active' => true]);
    $this->telegram = app(TelegramService::class);
});

it('logs a sent message with its channel and Telegram message id', function () {
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 4242]])]);

    $result = $this->telegram->sendMessageByConfig('ops', 'Shop is DOWN', 'MarkdownV2', true);

    expect(TelegramActivity::sole())->toMatchArray([
        'id' => $result['activity_id'],
        'message_text' => 'Shop is DOWN',
        'channel' => 'ops',
        'kind' => TelegramActivity::KIND_MESSAGE,
        'status' => TelegramActivity::STATUS_SENT,
        'error' => null,
        'telegram_message_id' => 4242,
        'parse_mode' => 'MarkdownV2',
        'disable_link_preview' => true,
    ]);
});

it('logs a message Telegram rejected, with its error', function () {
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => false, 'description' => "Bad Request: can't parse entities"], 400)]);

    $this->telegram->sendMessageByConfig('ops', 'Shop is DOWN (');

    expect(TelegramActivity::sole())
        ->status->toBe(TelegramActivity::STATUS_FAILED)
        ->error->toContain("can't parse entities")
        ->telegram_message_id->toBeNull();
});

it('logs a dropped connection without the bot token', function () {
    Sleep::fake();
    Http::fake(['api.telegram.org/*' => Http::failedConnection()]);

    $this->telegram->sendMessageByConfig('ops', 'Shop is DOWN');

    expect(TelegramActivity::sole())
        ->status->toBe(TelegramActivity::STATUS_FAILED)
        ->error->not->toContain('secret-token');
});

it('logs a message with no channel to go to as failed', function () {
    Http::fake();

    $this->telegram->sendMessageByConfig(null, 'Shop is DOWN');
    $this->telegram->sendMessageByConfig('missing', 'Shop is DOWN');

    Http::assertNothingSent();
    expect(TelegramActivity::orderBy('id')->get(['channel', 'status', 'error'])->toArray())->toBe([
        ['channel' => null, 'status' => 'failed', 'error' => 'No Telegram channel configured'],
        ['channel' => 'missing', 'status' => 'failed', 'error' => 'Bot token or chat ID not configured'],
    ]);
});

it('logs screenshots as photos, held while Telegram is paused', function () {
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 7]])]);

    $this->telegram->sendPhotoByConfig('ops', __FILE__);
    ConfigService::set('telegram_disabled', true);
    $this->telegram->sendPhotoByConfig('ops', __FILE__);

    expect(TelegramActivity::orderBy('id')->get(['kind', 'channel', 'status', 'telegram_message_id'])->toArray())->toBe([
        ['kind' => 'photo', 'channel' => 'ops', 'status' => 'sent', 'telegram_message_id' => 7],
        ['kind' => 'photo', 'channel' => 'ops', 'status' => 'held', 'telegram_message_id' => null],
    ]);
});

it('sends a photo with a caption, as a reply, and logs the caption as its text', function () {
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 8]])]);

    $this->telegram->sendPhotoByConfig('ops', __FILE__, caption: '✅ *Shop is back UP*', replyTo: 41);

    Http::assertSent(function (Request $request) {
        $fields = collect($request->data())->pluck('contents', 'name');

        return $fields['caption'] === '✅ *Shop is back UP*'
            && $fields['parse_mode'] === 'MarkdownV2'
            && $fields['reply_parameters'] === '{"message_id":41,"allow_sending_without_reply":true}';
    });
    expect(TelegramActivity::sole())
        ->kind->toBe('photo')
        ->message_text->toBe('✅ *Shop is back UP*')
        ->parse_mode->toBe('MarkdownV2');
});

it('sends a message as a reply', function () {
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 9]])]);

    $this->telegram->sendMessageByConfig('ops', 'Still DOWN', replyTo: 41);

    Http::assertSent(fn (Request $request) => $request['reply_parameters'] === ['message_id' => 41, 'allow_sending_without_reply' => true]);
});

it('logs an edit of an earlier message, held while Telegram is paused', function () {
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => true])]);

    $this->telegram->editMessageTextByConfig('ops', 41, 'Shop recovered');
    ConfigService::set('telegram_disabled', true);
    $this->telegram->editMessageTextByConfig('ops', 41, 'Shop recovered');

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/editMessageText')
        && $request['message_id'] === 41 && $request['text'] === 'Shop recovered');
    expect(TelegramActivity::orderBy('id')->get(['kind', 'status', 'telegram_message_id'])->toArray())->toBe([
        ['kind' => 'edit', 'status' => 'sent', 'telegram_message_id' => 41],
        ['kind' => 'edit', 'status' => 'held', 'telegram_message_id' => 41],
    ]);
});

it('keeps only the start of a long error', function () {
    Http::fake(['api.telegram.org/*' => Http::response(str_repeat('x', 5000), 400)]);

    $this->telegram->sendMessageByConfig('ops', 'Shop is DOWN');

    expect(mb_strlen(TelegramActivity::sole()->error))->toBe(TelegramActivity::MAX_ERROR_LENGTH);
});
