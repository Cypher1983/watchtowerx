<?php

declare(strict_types=1);

use App\Jobs\HandleTelegramUpdateJob;
use App\Jobs\SendIspOutageEmailJob;
use App\Jobs\SendSiteDownAlertJob;
use App\Models\Isp;
use App\Models\IspNotification;
use App\Models\MonitoredSystem;
use App\Models\TelegramConfig;
use App\Models\User;
use App\Services\ScreenshotService;
use App\Services\SystemServices\ConfigService;
use App\Services\TelegramAlertButtons;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    // The tests run in Africa/Johannesburg (phpunit.xml).
    $this->travelTo('2026-12-13 14:32:00');
    $this->seed(RolePermissionSeeder::class);
    ConfigService::set('send_monitored_site_notifications', true);
    ConfigService::set('telegram_disabled', false);
    Mail::fake();
    $this->mock(ScreenshotService::class, fn ($mock) => $mock->shouldReceive('capture')->andReturn(null));
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 501]])]);

    $this->channel = TelegramConfig::create([
        'name' => 'Ops', 'bot_token' => '123:token', 'chat_id' => '-100',
        'is_active' => true, 'webhook_connected_at' => now(),
    ]);
    $this->site = MonitoredSystem::factory()->create([
        'name' => 'Customer portal', 'url' => 'https://portal.example.com', 'telegram_config_id' => $this->channel->id,
        'is_active' => true, 'http_online' => false, 'is_online' => false, 'status' => 'Down',
        'last_downtime_at' => '2026-12-13 14:02:00',
    ]);
    $this->manager = tap(User::factory()->create(['name' => 'Ann Smith', 'telegram_user_id' => 777]))->assignRole('manager');
});

function press(string $data, int $fromId = 777): void
{
    HandleTelegramUpdateJob::dispatchSync('Ops', [
        'update_id' => 10,
        'callback_query' => [
            'id' => 'cb-1',
            'from' => ['id' => $fromId],
            'data' => $data,
            'message' => ['message_id' => 501, 'chat' => ['id' => -100, 'type' => 'supergroup']],
        ],
    ]);
}

/** @return list<ClientRequest> */
function sentTo(string $method): array
{
    return Http::recorded()->map(fn ($pair) => $pair[0])
        ->filter(fn (ClientRequest $request) => str_ends_with($request->url(), '/'.$method))
        ->values()->all();
}

it('puts Acknowledge and Mute buttons under a down alert', function () {
    app()->call([new SendSiteDownAlertJob($this->site, false, []), 'handle']);

    expect(sentTo('sendMessage')[0]['reply_markup'])->toBe(['inline_keyboard' => [[
        ['text' => '👀 Acknowledge', 'callback_data' => 'ack:'.$this->site->id],
        ['text' => '🔕 Mute 1 h', 'callback_data' => 'mute:'.$this->site->id],
    ]]]);
});

it('sends no buttons on a channel whose webhook is not connected', function () {
    $this->channel->update(['webhook_connected_at' => null]);

    app()->call([new SendSiteDownAlertJob($this->site, false, []), 'handle']);

    expect(sentTo('sendMessage')[0]->data())->not->toHaveKey('reply_markup');
});

it('acknowledges the outage for the linked user and says who in the chat', function () {
    press('ack:'.$this->site->id);

    $site = $this->site->fresh();
    expect($site->outage_acknowledged_by)->toBe($this->manager->id)
        ->and($site->isOutageAcknowledged())->toBeTrue();

    expect(sentTo('answerCallbackQuery')[0]['text'])->toBe('Acknowledged.');
    $reply = sentTo('sendMessage')[0];
    expect($reply['chat_id'])->toBe('-100')
        ->and($reply['text'])->toBe('👀 *Customer portal* acknowledged by *Ann Smith*')
        ->and($reply['reply_parameters']['message_id'])->toBe(501);
});

it('says who acknowledged first instead of acknowledging twice', function () {
    press('ack:'.$this->site->id);
    $bob = tap(User::factory()->create(['name' => 'Bob', 'telegram_user_id' => 888]))->assignRole('manager');

    press('ack:'.$this->site->id, 888);

    expect($this->site->fresh()->outage_acknowledged_by)->toBe($this->manager->id)
        ->and(sentTo('answerCallbackQuery')[1]['text'])->toBe('Already acknowledged by Ann Smith.')
        ->and(sentTo('answerCallbackQuery')[1]['show_alert'])->toBeTrue()
        ->and(sentTo('sendMessage'))->toHaveCount(1);
});

it('does not acknowledge a site that is back up', function () {
    $this->site->update(['is_online' => true, 'http_online' => true, 'status' => 'Up']);

    press('ack:'.$this->site->id);

    expect($this->site->fresh()->outage_acknowledged_by)->toBeNull()
        ->and(sentTo('answerCallbackQuery')[0]['text'])->toBe('Customer portal is not down any more.');
});

it('mutes the site for an hour and says until when', function () {
    press('mute:'.$this->site->id);

    $site = $this->site->fresh();
    expect($site->isInMaintenance())->toBeTrue()
        ->and($site->maintenance_suppress_alerts)->toBeTrue()
        ->and($site->maintenance_ends_at->equalTo(now()->addMinutes(TelegramAlertButtons::MUTE_MINUTES)))->toBeTrue();

    expect(sentTo('answerCallbackQuery')[0]['text'])->toBe('Alerts muted until 15:32 SAST.')
        ->and(sentTo('sendMessage')[0]['text'])->toBe('🔕 Alerts for *Customer portal* muted until 15:32 SAST by *Ann Smith*');
});

it('refuses someone who has not linked Telegram', function () {
    press('ack:'.$this->site->id, 999);

    expect($this->site->fresh()->outage_acknowledged_by)->toBeNull()
        ->and(sentTo('answerCallbackQuery')[0]['text'])->toContain('Link your Telegram account')
        ->and(sentTo('answerCallbackQuery')[0]['show_alert'])->toBeTrue()
        ->and(sentTo('sendMessage'))->toBe([]);
});

it('refuses a linked user without the permission', function () {
    tap(User::factory()->create(['telegram_user_id' => 555]))->assignRole('viewer');

    press('ack:'.$this->site->id, 555);
    press('mute:'.$this->site->id, 555);

    expect($this->site->fresh())
        ->outage_acknowledged_by->toBeNull()
        ->maintenance_ends_at->toBeNull();
    expect(collect(sentTo('answerCallbackQuery'))->pluck('text')->all())
        ->toBe(['You may not acknowledge outages.', 'You may not mute this site.']);
});

it('refuses a deactivated user', function () {
    $this->manager->update(['is_active' => false]);

    press('mute:'.$this->site->id);

    expect($this->site->fresh()->maintenance_ends_at)->toBeNull();
});

it('answers a button it does not know without acting', function () {
    press('delete:'.$this->site->id);
    press('ack:99999');

    expect(collect(sentTo('answerCallbackQuery'))->pluck('text')->all())
        ->toBe(['This button no longer does anything.', 'That site is no longer monitored.']);
});

it('adds an Email ISP button when the site ISP is set to ask and sending is on', function () {
    ConfigService::set('isp_email_sending', true);
    $isp = Isp::factory()->create(['name' => 'Fibre Co', 'support_email' => 'support@fibre.co', 'outage_email_policy' => Isp::EMAIL_POLICY_ASK]);
    $this->site->update(['isp_id' => $isp->id]);

    app()->call([new SendSiteDownAlertJob($this->site->fresh(), false, []), 'handle']);

    expect(sentTo('sendMessage')[0]['reply_markup']['inline_keyboard'][1])
        ->toBe([['text' => '📧 Email Fibre Co', 'callback_data' => 'isp:'.$this->site->id]]);
});

it('offers no Email ISP button for an ISP not set to ask, or while sending is off', function (string $policy, bool $sending) {
    ConfigService::set('isp_email_sending', $sending);
    $isp = Isp::factory()->create(['support_email' => 'support@fibre.co', 'outage_email_policy' => $policy]);
    $this->site->update(['isp_id' => $isp->id]);

    expect(app(TelegramAlertButtons::class)->forSite($this->site->fresh(), 'Ops')['inline_keyboard'])->toHaveCount(1);
})->with([
    'manual' => [Isp::EMAIL_POLICY_MANUAL, true],
    'automatic' => [Isp::EMAIL_POLICY_AUTO, true],
    'sending off' => [Isp::EMAIL_POLICY_ASK, false],
]);

it('emails the ISP once as the linked user and says who in the chat', function () {
    Queue::fake([SendIspOutageEmailJob::class]);
    ConfigService::set('isp_email_sending', true);
    $isp = Isp::factory()->create(['name' => 'Fibre Co', 'support_email' => 'support@fibre.co', 'outage_email_policy' => Isp::EMAIL_POLICY_ASK]);
    $this->site->update(['isp_id' => $isp->id]);

    press('isp:'.$this->site->id);
    press('isp:'.$this->site->id);

    $email = IspNotification::sole();
    expect($email->sent_by_user_id)->toBe($this->manager->id)
        ->and($email->channel)->toBe(IspNotification::CHANNEL_APP);
    Queue::assertPushed(SendIspOutageEmailJob::class, 1);
    expect(sentTo('answerCallbackQuery')[0]['text'])->toBe('Emailing Fibre Co.')
        ->and(sentTo('answerCallbackQuery')[1]['text'])->toBe('The ISP was already emailed about this outage.')
        ->and(sentTo('sendMessage')[0]['text'])->toBe('📧 *Fibre Co* emailed about *Customer portal* by *Ann Smith*');
});

it('refuses to email the ISP while sending is off or for a viewer', function () {
    Queue::fake([SendIspOutageEmailJob::class]);
    $isp = Isp::factory()->create(['support_email' => 'support@fibre.co', 'outage_email_policy' => Isp::EMAIL_POLICY_ASK]);
    $this->site->update(['isp_id' => $isp->id]);
    tap(User::factory()->create(['telegram_user_id' => 888]))->assignRole('viewer');

    press('isp:'.$this->site->id);
    ConfigService::set('isp_email_sending', true);
    press('isp:'.$this->site->id, 888);

    expect(IspNotification::count())->toBe(0)
        ->and(sentTo('answerCallbackQuery')[0]['text'])->toBe('Sending ISP outage emails is switched off in Settings.')
        ->and(sentTo('answerCallbackQuery')[1]['text'])->toBe("You may not email this site's ISP.");
});
