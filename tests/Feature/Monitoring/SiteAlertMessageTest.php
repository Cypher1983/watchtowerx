<?php

declare(strict_types=1);

use App\Jobs\SendSiteDownAlertJob;
use App\Jobs\SendSiteUpAlertJob;
use App\Models\Error;
use App\Models\Isp;
use App\Models\MonitoredSystem;
use App\Models\ResolvOutageTicket;
use App\Models\Server;
use App\Models\TelegramActivity;
use App\Models\TelegramConfig;
use App\Services\MonitoredSystemServices\SiteAlertMessage;
use App\Services\ScreenshotService;
use App\Services\SystemServices\ConfigService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

beforeEach(function () {
    // The tests run in Africa/Johannesburg (phpunit.xml).
    $this->travelTo('2026-12-13 14:32:00');
    $this->site = MonitoredSystem::factory()->create([
        'name' => 'Customer portal',
        'url' => 'https://portal.example.com',
        'server_id' => Server::factory()->create(['name' => 'web-01'])->id,
        'isp_id' => Isp::factory()->create(['name' => 'Fibre Co', 'support_email' => null, 'info_email' => null])->id,
        'is_active' => true, 'http_online' => false, 'is_online' => false, 'status' => 'Down',
        'last_downtime_at' => '2026-12-13 14:02:00',
    ]);
    $this->messages = app(SiteAlertMessage::class);
});

function timeoutError(MonitoredSystem $site): Error
{
    return Error::create([
        'system_id' => $site->id,
        'error_type' => 'TimeoutError',
        'error_code' => '28',
        'error_message' => 'Connection timed out',
        'occurred_at' => now(),
    ]);
}

it('says it all on the first line of a down alert, then the cause, place, time and links', function () {
    ResolvOutageTicket::create([
        'monitored_system_id' => $this->site->id, 'application_slug' => 'portal', 'status' => ResolvOutageTicket::STATUS_OPENED,
        'down_at' => '2026-12-13 14:02:00', 'reference_id' => 'TKT-00412', 'ticket_url' => 'https://resolv.example/tickets/412',
    ]);

    $lines = explode("\n", $this->messages->down($this->site, false, timeoutError($this->site)));

    expect($lines)->toBe([
        '🚨 *Customer portal is DOWN · 30 min*',
        'https://portal\.example\.com',
        '*Cause:* Connection timed out',
        '*Server:* web\-01 · *ISP:* Fibre Co',
        '*Down since:* 13 Dec 14:02 SAST',
        '_Nothing answered in time: the server may be down, overloaded or behind a firewall\._',
        '[Open in WatchTowerX]('.route('monitored-sites.show', $this->site).') · [Ticket TKT\-00412](https://resolv.example/tickets/412)',
    ]);
});

it('words a reminder as still down and leaves out what it does not know', function () {
    $this->site->update(['server_id' => null, 'isp_id' => null]);

    $message = $this->messages->down($this->site->fresh(), true, null);

    expect($message)->toStartWith('⏰ *Customer portal is still DOWN · 30 min*')
        ->not->toContain('Cause:')
        ->not->toContain('Server:')
        ->not->toContain('ISP:')
        ->not->toContain('Ticket');
});

it('gives a recovery the outage it ended, with exact times', function () {
    $this->site->update(['http_online' => true, 'is_online' => true, 'status' => 'Up']);

    expect(explode("\n", $this->messages->up($this->site, 412.4, 200)))->toBe([
        '✅ *Customer portal is back UP · down 30 min*',
        'https://portal\.example\.com',
        '*Response:* HTTP 200 in 412 ms',
        '*Down:* 13 Dec 14:02 SAST → 14:32 SAST',
        '[Open in WatchTowerX]('.route('monitored-sites.show', $this->site).')',
    ]);
});

it('says when the site answers again but its system is still down', function () {
    $this->site->update(['http_online' => true, 'beacon_online' => false, 'is_online' => false]);

    expect($this->messages->up($this->site, 300, 200))
        ->toStartWith('✅ *Customer portal answers again · down 30 min*')
        ->toContain('_This signal recovered, but the system is still down: Down \(beacon silent\)\._');
});

it('lists each site of a server outage on its own line, under one title', function () {
    $shop = MonitoredSystem::factory()->create([
        'name' => 'Shop', 'server_id' => $this->site->server_id, 'isp_id' => null, 'is_active' => true, 'http_online' => false, 'is_online' => false,
        'last_downtime_at' => '2026-12-13 14:20:00', 'last_error' => 'HTTP 502',
    ]);
    $this->site->update(['last_error' => 'Connection timed out']);

    $lines = explode("\n", $this->messages->serverDown(new Collection([$this->site, $shop]), 0, 'web-01', false));

    expect($lines)->toBe([
        '🚨 *web\\-01: both sites DOWN · 30 min*',
        '• [Customer portal]('.route('monitored-sites.show', $this->site).') · Connection timed out',
        '• [Shop]('.route('monitored-sites.show', $shop).') · HTTP 502',
        '*Down since:* 13 Dec 14:02 SAST',
        '[Open web\\-01]('.route('servers.show', $this->site->server_id).')',
    ]);
    expect($this->messages->serverDown(new Collection([$this->site, $shop]), 1, 'web-01', true))
        ->toStartWith('⏰ *web\\-01: 2 sites still DOWN, 1 still up · 30 min*');
});

it('links one ISP email per ISP of a server outage', function () {
    $this->site->isp->update(['support_email' => 'support@fibre.co']);
    $shop = MonitoredSystem::factory()->create([
        'name' => 'Shop', 'server_id' => $this->site->server_id, 'isp_id' => $this->site->isp_id,
        'is_active' => true, 'http_online' => false, 'is_online' => false, 'last_downtime_at' => '2026-12-13 14:20:00',
    ]);
    $wiki = MonitoredSystem::factory()->create([
        'name' => 'Wiki', 'server_id' => $this->site->server_id,
        'isp_id' => Isp::factory()->create(['name' => 'Other Net', 'support_email' => 'help@other.net'])->id,
        'is_active' => true, 'http_online' => false, 'is_online' => false, 'last_downtime_at' => '2026-12-13 14:20:00',
    ]);

    $last = collect(explode("\n", $this->messages->serverDown(new Collection([$this->site, $shop, $wiki]), 0, 'web-01', false)))->last();

    expect($last)->toStartWith('[Open web\\-01](')
        ->toContain('[📧 Email Fibre Co](')
        ->toContain('/isp-outage-email/isp/'.$this->site->isp_id)
        ->toContain('[📧 Email Other Net](')
        ->toContain('/isp-outage-email/'.$wiki->id);
});

it('lists each site of a server recovery with its check, and the sites still down', function () {
    $shop = MonitoredSystem::factory()->create(['name' => 'Shop', 'server_id' => null, 'is_active' => true, 'http_online' => true, 'is_online' => true]);
    $this->site->update(['http_online' => true, 'is_online' => true, 'server_id' => null]);
    $checks = [$this->site->id => ['response_time' => 412.0, 'status_code' => 200], $shop->id => ['response_time' => 98.6, 'status_code' => 200]];

    $lines = explode("\n", $this->messages->serverUp(new Collection([$this->site->fresh(), $shop]), $checks, collect(['Wiki']), '203.0.113.7'));

    expect($lines)->toBe([
        '✅ *203\\.0\\.113\\.7: 2 sites back UP, 1 still down · down 30 min*',
        '• [Customer portal]('.route('monitored-sites.show', $this->site).') · HTTP 200 in 412 ms',
        '• [Shop]('.route('monitored-sites.show', $shop).') · HTTP 200 in 99 ms',
        '*Still down:* Wiki',
        '*Down:* 13 Dec 14:02 SAST → 14:32 SAST',
    ]);
});

it('writes durations short', function (int $minutes, string $expected) {
    expect(SiteAlertMessage::duration($minutes))->toBe($expected);
})->with([
    [0, '1 min'],
    [3, '3 min'],
    [60, '1 h'],
    [125, '2 h 5 min'],
    [1440, '1 d'],
    [1620, '1 d 3 h'],
]);

describe('screenshots', function () {
    beforeEach(function () {
        ConfigService::set('send_monitored_site_notifications', true);
        ConfigService::set('telegram_disabled', false);
        $channel = TelegramConfig::create(['name' => 'Ops', 'bot_token' => '123:token', 'chat_id' => '-100', 'is_active' => true]);
        $this->site->update(['telegram_config_id' => $channel->id]);
        Mail::fake();
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 901]])]);
        $this->mock(ScreenshotService::class, fn ($mock) => $mock->shouldReceive('capture')->andReturnUsing(function () {
            $path = tempnam(sys_get_temp_dir(), 'shot');
            file_put_contents($path, 'png');

            return $path;
        }));
    });

    it('sends a recovery as one post: the screenshot with the alert as its caption', function () {
        $this->site->update(['http_online' => true, 'is_online' => true, 'status' => 'Up']);

        app()->call([new SendSiteUpAlertJob($this->site, 412.0, 200, []), 'handle']);

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/sendPhoto')
            && collect($request->data())->contains(fn ($part) => $part['name'] === 'caption' && str_starts_with($part['contents'], '✅ *Customer portal is back UP')));
        expect(TelegramActivity::sole())
            ->kind->toBe(TelegramActivity::KIND_PHOTO)
            ->message_text->toStartWith('✅ *Customer portal is back UP');
    });

    it('sends a down alert at once and its screenshot as a reply to it', function () {
        app()->call([new SendSiteDownAlertJob($this->site, false, []), 'handle']);

        $sent = Http::recorded()->map(fn ($pair) => $pair[0]);
        expect($sent)->toHaveCount(2)
            ->and($sent[0]->url())->toEndWith('/sendMessage')
            ->and($sent[0]['text'])->toStartWith('🚨 *Customer portal is DOWN')
            ->and($sent[1]->url())->toEndWith('/sendPhoto')
            ->and(collect($sent[1]->data())->firstWhere('name', 'reply_parameters')['contents'])
            ->toBe('{"message_id":901,"allow_sending_without_reply":true}');
    });
});
