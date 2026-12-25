<?php

declare(strict_types=1);

use App\Enums\TelegramAlertType;
use App\Jobs\SendDailyDigestJob;
use App\Mail\DailyDigest;
use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemCronJob;
use App\Models\MonitoredSystemStatusLog;
use App\Models\ScheduledTask;
use App\Models\SecurityFinding;
use App\Models\Server;
use App\Models\TelegramAlertRoute;
use App\Models\TelegramConfig;
use App\Models\User;
use App\Services\Digest\DailyDigestMessage;
use App\Services\Digest\DailyDigestService;
use App\Services\SystemServices\ConfigService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-12-13 07:00:00');
});

function digestSite(array $attributes = []): MonitoredSystem
{
    return MonitoredSystem::factory()->create(array_merge([
        'is_active' => true, 'is_online' => true, 'http_online' => true, 'status' => 'Up', 'isp_id' => null,
        'ssl_expires_at' => null, 'domain_expires_at' => null,
    ], $attributes));
}

function digestOutage(MonitoredSystem $site, string $downAt): void
{
    $down = Carbon::parse($downAt);
    MonitoredSystemStatusLog::create(['monitored_system_id' => $site->id, 'status' => 'Up', 'checked_at' => $down->copy()->subMinute(), 'source' => 'http']);
    MonitoredSystemStatusLog::create(['monitored_system_id' => $site->id, 'status' => 'Down', 'checked_at' => $down, 'source' => 'http']);
    MonitoredSystemStatusLog::create(['monitored_system_id' => $site->id, 'status' => 'Up', 'checked_at' => $down->copy()->addMinutes(5), 'source' => 'http']);
}

it('counts the outages of the last 24 hours per site, most first', function () {
    $portal = digestSite(['name' => 'Customer portal']);
    $shop = digestSite(['name' => 'Shop']);
    digestSite(['name' => 'Quiet site']);
    digestOutage($shop, '2026-12-12 09:00:00');
    digestOutage($shop, '2026-12-12 15:00:00');
    digestOutage($portal, '2026-12-13 02:00:00');
    digestOutage($portal, '2026-12-12 06:00:00'); // before the period

    $digest = app(DailyDigestService::class)->build();

    expect($digest['sites'])->toBe(3)
        ->and($digest['outage_total'])->toBe(3)
        ->and($digest['outages'])->toBe([
            ['id' => $shop->id, 'name' => 'Shop', 'count' => 2],
            ['id' => $portal->id, 'name' => 'Customer portal', 'count' => 1],
        ])
        ->and($digest['from']->toDateTimeString())->toBe('2026-12-12 07:00:00');
});

it('lists the sites down now, longest first, with who acknowledged them', function () {
    $ann = User::factory()->create(['name' => 'Ann Smith']);
    digestSite(['name' => 'Recent', 'is_online' => false, 'last_downtime_at' => '2026-12-13 06:30:00']);
    digestSite(['name' => 'Old', 'is_online' => false, 'last_downtime_at' => '2026-12-12 22:00:00',
        'outage_acknowledged_at' => '2026-12-12 22:10:00', 'outage_acknowledged_by' => $ann->id]);
    digestSite(['name' => 'Paused', 'is_active' => false, 'is_online' => false]);

    $down = app(DailyDigestService::class)->build()['down'];

    expect(array_column($down, 'name'))->toBe(['Old', 'Recent'])
        ->and($down[0]['acknowledged_by'])->toBe('Ann Smith')
        ->and($down[1]['acknowledged_by'])->toBeNull();
});

it('lists certificates and domains expiring within 30 days, soonest first', function () {
    digestSite(['name' => 'Portal', 'ssl_expires_at' => '2026-12-20 12:00:00', 'domain_expires_at' => '2027-06-01 00:00:00']);
    digestSite(['name' => 'Shop', 'domain_expires_at' => '2026-12-10 00:00:00']);
    digestSite(['name' => 'Far', 'ssl_expires_at' => '2027-02-01 00:00:00']);
    digestSite(['name' => 'Paused', 'is_active' => false, 'ssl_expires_at' => '2026-12-14 00:00:00']);

    $expiring = app(DailyDigestService::class)->build()['expiring'];

    expect(array_map(fn (array $e) => [$e['name'], $e['kind'], $e['days']], $expiring))->toBe([
        ['Shop', 'domain', -4],
        ['Portal', 'ssl', 7],
    ]);
});

it('lists the cron jobs that need attention on active systems', function () {
    $portal = digestSite(['name' => 'Portal']);
    $paused = digestSite(['name' => 'Paused', 'is_active' => false]);
    MonitoredSystemCronJob::create(['monitored_system_id' => $portal->id, 'name' => 'backup', 'status' => 'failed', 'last_reported_at' => now()]);
    MonitoredSystemCronJob::create(['monitored_system_id' => $portal->id, 'name' => 'reports', 'status' => 'success', 'overdue' => true, 'last_reported_at' => now()]);
    MonitoredSystemCronJob::create(['monitored_system_id' => $portal->id, 'name' => 'cleanup', 'status' => 'success', 'last_reported_at' => now()]);
    MonitoredSystemCronJob::create(['monitored_system_id' => $paused->id, 'name' => 'backup', 'status' => 'failed', 'last_reported_at' => now()]);

    expect(app(DailyDigestService::class)->build()['cron'])->toBe([
        ['system_id' => $portal->id, 'system' => 'Portal', 'name' => 'backup', 'problem' => 'failed'],
        ['system_id' => $portal->id, 'system' => 'Portal', 'name' => 'reports', 'problem' => 'overdue'],
    ]);
});

it('writes the digest as one Telegram message with a section per kind of news', function () {
    $ann = User::factory()->create(['name' => 'Ann Smith']);
    $portal = digestSite(['name' => 'Customer portal', 'is_online' => false, 'last_downtime_at' => '2026-12-13 04:30:00',
        'outage_acknowledged_at' => '2026-12-13 04:40:00', 'outage_acknowledged_by' => $ann->id]);
    $shop = digestSite(['name' => 'Shop (EU)', 'domain_expires_at' => '2026-12-20 12:00:00']);
    digestOutage($shop, '2026-12-12 09:00:00');
    MonitoredSystemCronJob::create(['monitored_system_id' => $portal->id, 'name' => 'backup', 'status' => 'failed', 'last_reported_at' => now()]);

    $text = app(DailyDigestMessage::class)->telegram(app(DailyDigestService::class)->build());

    expect($text)
        ->toContain('*Daily digest* · Sun 13 Dec')
        ->toContain('🔴 *Down now* \(1\)')
        ->toContain('[Customer portal](http://localhost/monitored-sites/'.$portal->id.') · down 2 h 30 min · 👀 Ann Smith')
        ->toContain('📉 *Outages, last 24 h*: 1 on 1 site')
        ->toContain('[Shop \(EU\)](http://localhost/monitored-sites/'.$shop->id.') × 1')
        ->toContain('Shop \(EU\) domain expires in 7 days')
        ->toContain('Customer portal: backup failed')
        ->toContain('2 sites monitored · [Open the dashboard](http://localhost/dashboard)')
        ->not->toContain('All quiet');
});

it('says all is quiet when there is nothing to report', function () {
    digestSite(['name' => 'Portal']);

    $text = app(DailyDigestMessage::class)->telegram(app(DailyDigestService::class)->build());

    expect($text)->toContain('All quiet')->not->toContain('Down now')->not->toContain('Outages');
});

it('cuts a long section to ten lines', function () {
    foreach (range(1, 12) as $i) {
        digestSite(['name' => sprintf('Site %02d', $i), 'is_online' => false, 'last_downtime_at' => now()->subMinutes($i)]);
    }

    $text = app(DailyDigestMessage::class)->telegram(app(DailyDigestService::class)->build());

    expect($text)->toContain('Site 12')->toContain('Site 03')->not->toContain('Site 02')
        ->toContain('…and 2 more');
});

it('renders the digest email with every section and a headline subject', function () {
    $portal = digestSite(['name' => 'Customer portal', 'is_online' => false, 'last_downtime_at' => '2026-12-13 06:00:00']);
    $shop = digestSite(['name' => 'Shop', 'ssl_expires_at' => '2026-12-14 12:00:00']);
    digestOutage($shop, '2026-12-12 09:00:00');
    digestOutage($shop, '2026-12-12 10:00:00');
    MonitoredSystemCronJob::create(['monitored_system_id' => $portal->id, 'name' => 'backup', 'status' => 'success', 'overdue' => true, 'last_reported_at' => now()]);

    $mail = new DailyDigest(app(DailyDigestService::class)->build());

    $mail->assertHasSubject('Daily digest: 1 down now, 2 outages in 24 h, 1 expiring soon, 1 cron job needing attention');
    $mail->assertSeeInOrderInHtml(['Down now (1)', 'Customer portal', 'down 1 h · not acknowledged',
        'Outages in the last 24 hours (1)', 'Shop', '2 outages',
        'Certificates and domains expiring soon (1)', 'Certificate expires tomorrow',
        'Cron jobs needing attention (1)', 'backup overdue', '2 sites monitored']);
});

it('says all is quiet in the email when there is nothing to report', function () {
    digestSite(['name' => 'Portal']);

    $mail = new DailyDigest(app(DailyDigestService::class)->build());

    $mail->assertHasSubject('Daily digest: all quiet');
    $mail->assertSeeInHtml('All quiet');
    $mail->assertDontSeeInHtml('Down now');
});

/** @return list<ClientRequest> */
function digestTelegramMessages(): array
{
    return Http::recorded()->map(fn ($pair) => $pair[0])
        ->filter(fn (ClientRequest $request) => str_ends_with($request->url(), '/sendMessage'))
        ->values()->all();
}

function digestSetUpChannels(): void
{
    test()->seed(RolePermissionSeeder::class);
    ConfigService::set('send_monitored_site_notifications', true);
    ConfigService::set('send_monitored_site_email', true);
    ConfigService::set('telegram_disabled', false);
    Mail::fake();
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 900]])]);
    $monitoring = TelegramConfig::create(['name' => 'Monitoring', 'bot_token' => '123:token', 'chat_id' => '-100', 'is_active' => true]);
    ConfigService::set('monitoring_telegram_config_id', $monitoring->id);
}

it('sends the digest to the monitoring channel without a sound', function () {
    digestSetUpChannels();
    digestSite(['name' => 'Portal']);

    SendDailyDigestJob::dispatchSync();

    $messages = digestTelegramMessages();
    expect($messages)->toHaveCount(1)
        ->and($messages[0]['chat_id'])->toBe('-100')
        ->and($messages[0]['text'])->toContain('Daily digest')->toContain('All quiet')
        ->and($messages[0]['disable_notification'])->toBeTrue();
});

it('emails the active users who asked for the digest and may see the sites', function () {
    digestSetUpChannels();
    digestSite(['name' => 'Portal']);
    tap(User::factory()->create(['email' => 'ann@example.com', 'daily_digest' => true]))->assignRole('manager');
    tap(User::factory()->create(['email' => 'bob@example.com', 'daily_digest' => false]))->assignRole('manager');
    tap(User::factory()->create(['email' => 'cat@example.com', 'daily_digest' => true, 'is_active' => false]))->assignRole('manager');
    User::factory()->create(['email' => 'dan@example.com', 'daily_digest' => true]);

    SendDailyDigestJob::dispatchSync();

    Mail::assertSent(DailyDigest::class, 1);
    Mail::assertSent(DailyDigest::class, fn (DailyDigest $mail) => $mail->hasTo('ann@example.com'));
});

it('sends nothing on a channel whose notifications are off', function () {
    digestSetUpChannels();
    ConfigService::set('send_monitored_site_notifications', false);
    ConfigService::set('send_monitored_site_email', false);
    tap(User::factory()->create(['email' => 'ann@example.com', 'daily_digest' => true]))->assignRole('manager');

    SendDailyDigestJob::dispatchSync();

    expect(digestTelegramMessages())->toBe([]);
    Mail::assertNothingSent();
});

it('queues the digest from the digest:send command, an allowed scheduled task', function () {
    Queue::fake();

    $this->artisan('digest:send')->expectsOutputToContain('Daily digest queued')->assertSuccessful();

    Queue::assertPushed(SendDailyDigestJob::class);
    expect(ScheduledTask::isAllowedCommand('digest:send'))->toBeTrue()
        ->and(ScheduledTask::where('command', 'digest:send')->sole())
        ->cron_expression->toBe('0 7 * * *')
        ->is_enabled->toBeTrue();
});

it('lets users subscribe to the digest email from their profile', function () {
    $ann = User::factory()->create();

    $this->actingAs($ann)->from(route('profile.edit'))
        ->patch(route('profile.daily-digest.update'), ['daily_digest' => true])
        ->assertRedirect(route('profile.edit'));
    expect($ann->fresh()->daily_digest)->toBeTrue();

    $this->actingAs($ann)->patch(route('profile.daily-digest.update'), ['daily_digest' => false]);
    expect($ann->fresh()->daily_digest)->toBeFalse();

    $this->actingAs($ann)->patch(route('profile.daily-digest.update'), [])->assertSessionHasErrors('daily_digest');
});

function digestFinding(MonitoredSystem|Server $subject, array $attributes = []): SecurityFinding
{
    return SecurityFinding::create([
        'subject_type' => $subject->getMorphClass(),
        'subject_id' => $subject->id,
        'source' => 'debug_mode',
        'fingerprint' => Str::uuid()->toString(),
        'severity' => 'high',
        'title' => 'Debug mode is on in production',
        'first_seen_at' => now()->subHour(),
        'last_seen_at' => now(),
        ...$attributes,
    ]);
}

it('counts the open high and critical security findings and lists the new ones, worst first', function () {
    $portal = digestSite(['name' => 'Portal']);
    $server = Server::factory()->create(['name' => 'prod-web']);
    digestFinding($portal, ['title' => 'PHP 8.1 is end of life']);
    digestFinding($server, ['severity' => 'critical', 'title' => 'Pending security updates']);
    digestFinding($portal, ['first_seen_at' => now()->subDays(3), 'title' => 'Old one']);
    digestFinding($portal, ['severity' => 'medium']);
    digestFinding($portal, ['resolved_at' => now()]);

    $security = app(DailyDigestService::class)->build()['security'];

    expect($security['critical'])->toBe(1)
        ->and($security['high'])->toBe(2)
        ->and($security['new'])->toBe([
            ['severity' => 'critical', 'title' => 'Pending security updates', 'subject' => 'prod-web', 'url' => route('servers.show', $server)],
            ['severity' => 'high', 'title' => 'PHP 8.1 is end of life', 'subject' => 'Portal', 'url' => route('monitored-sites.show', $portal)],
        ]);
});

it('adds a security section to the Telegram digest while findings are open', function () {
    $portal = digestSite(['name' => 'Portal']);
    digestFinding($portal, ['severity' => 'critical']);
    digestFinding($portal, ['first_seen_at' => now()->subDays(3)]);

    $text = app(DailyDigestMessage::class)->telegram(app(DailyDigestService::class)->build());

    expect($text)
        ->toContain('🛡️ *Security*: 1 critical, 1 high open · [overview](http://localhost/security)')
        ->toContain("New in the last 24 hours:\n🔴 [Portal](http://localhost/monitored-sites/{$portal->id}): Debug mode is on in production")
        ->not->toContain('All quiet');
});

it('says no security finding is new when the open ones are older', function () {
    digestFinding(digestSite(['name' => 'Portal']), ['first_seen_at' => now()->subDays(3)]);

    $text = app(DailyDigestMessage::class)->telegram(app(DailyDigestService::class)->build());

    expect($text)->toContain('*Security*: 1 high open')->toContain('None new in the last 24 hours\.');
});

it('adds the security findings to the digest email', function () {
    $portal = digestSite(['name' => 'Portal']);
    digestFinding($portal, ['severity' => 'critical']);

    $mail = new DailyDigest(app(DailyDigestService::class)->build());

    $mail->assertHasSubject('Daily digest: 1 security finding open');
    $mail->assertSeeInOrderInHtml(['New security findings (1)', 'Portal', 'Critical: Debug mode is on in production',
        'Open high and critical security findings:', '1 critical']);
    $mail->assertDontSeeInHtml('All quiet');
});

it('sends the digest to the channel chosen for it', function () {
    digestSetUpChannels();
    TelegramAlertRoute::create(['alert_type' => TelegramAlertType::DailyDigest, 'telegram_config_id' => TelegramConfig::create(['name' => 'Own', 'bot_token' => '123:own', 'chat_id' => '-200', 'is_active' => true])->id]);

    SendDailyDigestJob::dispatchSync();

    expect(digestTelegramMessages())->toHaveCount(1)
        ->and(digestTelegramMessages()[0]['chat_id'])->toBe('-200');
});

it('still emails the digest while it is off on Telegram', function () {
    digestSetUpChannels();
    TelegramAlertRoute::create(['alert_type' => TelegramAlertType::DailyDigest, 'is_off' => true]);
    tap(User::factory()->create(['email' => 'ann@example.com', 'daily_digest' => true]))->assignRole('manager');

    SendDailyDigestJob::dispatchSync();

    expect(digestTelegramMessages())->toBe([]);
    Mail::assertSent(DailyDigest::class, 1);
});
