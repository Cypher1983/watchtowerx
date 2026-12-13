<?php

declare(strict_types=1);

use App\Jobs\SendSiteDownAlertJob;
use App\Jobs\SendSiteUpAlertJob;
use App\Models\MonitoredSystem;
use App\Models\TelegramActivity;
use App\Models\TelegramConfig;
use App\Models\TelegramIncidentPost;
use App\Services\ScreenshotService;
use App\Services\SystemServices\ConfigService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

beforeEach(function () {
    // The tests run in Africa/Johannesburg (phpunit.xml).
    $this->travelTo('2026-12-13 14:32:00');
    ConfigService::set('send_monitored_site_notifications', true);
    ConfigService::set('telegram_disabled', false);
    Mail::fake();
    $this->mock(ScreenshotService::class, fn ($mock) => $mock->shouldReceive('capture')->andReturn(null));
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 501]])]);

    $channel = TelegramConfig::create(['name' => 'Ops', 'bot_token' => '123:token', 'chat_id' => '-100', 'is_active' => true]);
    $this->site = MonitoredSystem::factory()->create([
        'name' => 'Customer portal', 'url' => 'https://portal.example.com', 'telegram_config_id' => $channel->id,
        'is_active' => true, 'http_online' => false, 'is_online' => false, 'status' => 'Down',
        'last_downtime_at' => '2026-12-13 14:02:00',
    ]);
});

/** @return list<Request> */
function telegramRequests(): array
{
    return Http::recorded()->map(fn ($pair) => $pair[0])->values()->all();
}

function downAlert(MonitoredSystem $site, bool $reminder = false): void
{
    app()->call([new SendSiteDownAlertJob($site, $reminder, []), 'handle']);
}

it('keeps the down alert as the outage post', function () {
    downAlert($this->site);

    expect(TelegramIncidentPost::sole())
        ->monitored_system_id->toBe($this->site->id)
        ->channel->toBe('Ops')
        ->telegram_message_id->toBe(501)
        ->telegram_activity_id->toBe(TelegramActivity::sole()->id)
        ->down_at->toDateTimeString()->toBe('2026-12-13 14:02:00')
        ->closed_at->toBeNull();
});

it('sends a reminder as a short reply to the outage post', function () {
    downAlert($this->site);
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 502]])]);
    $this->travel(15)->minutes();

    downAlert($this->site, reminder: true);

    $reminder = telegramRequests()[0]; // the fake above starts a new record
    expect($reminder['text'])->toBe('⏰ *Still DOWN · 45 min*')
        ->and($reminder['reply_parameters'])->toBe(['message_id' => 501, 'allow_sending_without_reply' => true])
        ->and(TelegramIncidentPost::count())->toBe(1);
});

it('sends a reminder whole, as the new post, when the outage has no post', function () {
    TelegramIncidentPost::create([
        'monitored_system_id' => $this->site->id, 'channel' => 'Ops', 'telegram_message_id' => 400,
        'down_at' => '2026-12-12 09:00:00', // an earlier outage whose recovery never reached Telegram
    ]);

    downAlert($this->site, reminder: true);

    $sent = telegramRequests()[0];
    expect($sent['text'])->toStartWith('⏰ *Customer portal is still DOWN · 30 min*')
        ->and($sent->data())->not->toHaveKey('reply_parameters')
        ->and(TelegramIncidentPost::open()->sole()->telegram_message_id)->toBe(501)
        ->and(TelegramIncidentPost::where('telegram_message_id', 400)->value('closed_at'))->not->toBeNull();
});

it('answers the outage post on recovery and edits it to say recovered', function () {
    downAlert($this->site);
    $original = TelegramActivity::sole()->message_text;
    $this->site->update(['http_online' => true, 'is_online' => true, 'status' => 'Up']);

    app()->call([new SendSiteUpAlertJob($this->site, 300.0, 200, []), 'handle']);

    [, $up, $edit] = telegramRequests();
    expect($up['text'])->toStartWith('✅ *Customer portal is back UP · down 30 min*')
        ->and($up['reply_parameters']['message_id'])->toBe(501)
        ->and($edit->url())->toEndWith('/editMessageText')
        ->and($edit['message_id'])->toBe(501)
        ->and($edit['text'])->toBe(implode("\n", [
            '✅ *Customer portal recovered · down 30 min*',
            ...array_slice(explode("\n", $original), 1),
        ]))
        ->and(TelegramIncidentPost::sole()->closed_at)->not->toBeNull()
        ->and(TelegramActivity::latest('id')->first())
        ->kind->toBe(TelegramActivity::KIND_EDIT)
        ->telegram_message_id->toBe(501);
});

it('edits the post once however often the recovery runs', function () {
    downAlert($this->site);
    $this->site->update(['http_online' => true, 'is_online' => true, 'status' => 'Up']);

    app()->call([new SendSiteUpAlertJob($this->site, 300.0, 200, []), 'handle']);
    app()->call([new SendSiteUpAlertJob($this->site, 300.0, 200, []), 'handle']);

    expect(collect(telegramRequests())->filter(fn (Request $request) => str_ends_with($request->url(), '/editMessageText')))->toHaveCount(1);
});

it('counts outage posts as history that a permanent delete must keep', function () {
    downAlert($this->site);

    expect($this->site->historyCounts())->toHaveKey('Telegram incident posts', 1);
});
