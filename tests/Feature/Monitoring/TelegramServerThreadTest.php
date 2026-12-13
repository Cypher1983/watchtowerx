<?php

declare(strict_types=1);

use App\Jobs\SendServerDownAlertJob;
use App\Jobs\SendServerUpAlertJob;
use App\Jobs\SendSiteUpAlertJob;
use App\Models\MonitoredSystem;
use App\Models\Server;
use App\Models\TelegramConfig;
use App\Models\TelegramIncidentPost;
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
    ConfigService::set('send_monitored_site_notifications', true);
    ConfigService::set('telegram_disabled', false);
    Mail::fake();
    $this->mock(ScreenshotService::class, fn ($mock) => $mock->shouldReceive('capture')->andReturn(null));
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 501]])]);

    $channel = TelegramConfig::create(['name' => 'Ops', 'bot_token' => '123:token', 'chat_id' => '-100', 'is_active' => true]);
    $server = Server::factory()->create(['name' => 'web-01']);
    $this->sites = new Collection(collect(['Shop', 'Blog'])->map(fn (string $name) => MonitoredSystem::factory()->create([
        'name' => $name, 'server_id' => $server->id, 'telegram_config_id' => $channel->id, 'is_active' => true,
        'http_checks_enabled' => true, 'enable_beaconx_monitoring' => false,
        'http_online' => false, 'is_online' => false, 'status' => 'Down', 'last_downtime_at' => '2026-12-13 14:02:00',
    ]))->all());

    // The combined alert: the post of both outages.
    app()->call([new SendServerDownAlertJob($this->sites, false, [], 'web-01'), 'handle']);
});

/** @return list<Request> */
function sentAfterTheAlert(): array
{
    return Http::recorded()->map(fn ($pair) => $pair[0])->slice(1)->values()->all();
}

function backUp(MonitoredSystem $site): MonitoredSystem
{
    $site->update(['http_online' => true, 'is_online' => true, 'status' => 'Up']);

    return $site;
}

it('keeps a combined alert as the post of each site it lists', function () {
    expect(TelegramIncidentPost::orderBy('id')->get(['monitored_system_id', 'telegram_message_id'])->toArray())->toBe([
        ['monitored_system_id' => $this->sites[0]->id, 'telegram_message_id' => 501],
        ['monitored_system_id' => $this->sites[1]->id, 'telegram_message_id' => 501],
    ]);
});

it('sends a combined reminder as a short reply to the shared post', function () {
    app()->call([new SendServerDownAlertJob($this->sites, true, [], 'web-01'), 'handle']);

    [$reminder] = sentAfterTheAlert();
    expect($reminder['text'])->toBe('⏰ *web\-01: 2 sites still DOWN · 30 min*')
        ->and($reminder['reply_parameters']['message_id'])->toBe(501)
        ->and(TelegramIncidentPost::count())->toBe(2);
});

it('ticks each site in the shared post as it recovers, and the title when the last is back', function () {
    app()->call([new SendSiteUpAlertJob(backUp($this->sites[0]), 300.0, 200, []), 'handle']);
    app()->call([new SendSiteUpAlertJob(backUp($this->sites[1]), 300.0, 200, []), 'handle']);

    [$shopUp, $shopEdit, $blogUp, $blogEdit] = sentAfterTheAlert();
    expect($shopUp['reply_parameters']['message_id'])->toBe(501)
        ->and($blogUp['reply_parameters']['message_id'])->toBe(501);

    $shopLines = explode("\n", $shopEdit['text']);
    expect($shopLines[0])->toStartWith('🚨 *web\-01: both sites DOWN')
        ->and($shopLines[1])->toStartWith('✅ [Shop](')
        ->and($shopLines[2])->toStartWith('• [Blog](');

    $blogLines = explode("\n", $blogEdit['text']);
    expect($blogLines[0])->toBe('✅ *web\-01: all sites recovered · down 30 min*')
        ->and($blogLines[1])->toStartWith('✅ [Shop](')
        ->and($blogLines[2])->toStartWith('✅ [Blog](')
        ->and(TelegramIncidentPost::open()->count())->toBe(0);
});

it('answers the shared post once when the sites come back together', function () {
    $checks = $this->sites->mapWithKeys(fn ($site) => [$site->id => ['response_time' => 120.0, 'status_code' => 200]])->all();
    $this->sites->each(fn (MonitoredSystem $site) => backUp($site));

    app()->call([new SendServerUpAlertJob($this->sites, $checks, [], 'web-01'), 'handle']);

    [$up, $edit] = sentAfterTheAlert();
    expect(sentAfterTheAlert())->toHaveCount(2)
        ->and($up['text'])->toStartWith('✅ *web\-01: both sites back UP')
        ->and($up['reply_parameters']['message_id'])->toBe(501)
        ->and($edit->url())->toEndWith('/editMessageText')
        ->and(explode("\n", $edit['text'])[0])->toBe('✅ *web\-01: all sites recovered · down 30 min*');
});
