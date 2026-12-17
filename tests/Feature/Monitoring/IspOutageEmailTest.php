<?php

declare(strict_types=1);

use App\Jobs\SendIspOutageEmailJob;
use App\Jobs\SendSiteDownAlertJob;
use App\Models\AlertContact;
use App\Models\Isp;
use App\Models\IspNotification;
use App\Models\MonitoredSystem;
use App\Services\MonitoredSystemServices\IspOutageEmailService;
use App\Services\ScreenshotService;
use App\Services\SystemServices\ConfigService;
use App\Services\TelegramService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;

uses(RefreshDatabase::class);

function downSiteOn(?Isp $isp, string $url = 'https://head-office.example.com'): MonitoredSystem
{
    return MonitoredSystem::factory()->create([
        'name' => 'Head Office',
        'url' => $url,
        'isp_id' => $isp?->id,
        'is_active' => true, 'http_online' => false, 'beacon_online' => false, 'http_checks_enabled' => false,
        'consecutive_failures' => 4,
    ]);
}

it('addresses the outage email to support with the CC contacts', function () {
    $isp = Isp::factory()->create([
        'name' => 'Fibre Co', 'support_email' => 'support@fibre.co', 'info_email' => 'info@fibre.co',
        'cc_emails' => ['accounts@fibre.co', 'noc@fibre.co'],
    ]);

    $mailto = app(IspOutageEmailService::class)->mailtoFor(downSiteOn($isp));
    parse_str((string) parse_url($mailto, PHP_URL_QUERY), $query);

    expect($mailto)->toStartWith('mailto:support%40fibre.co?')
        ->and($query['cc'])->toBe('accounts@fibre.co,noc@fibre.co')
        ->and($query['subject'])->toBe('Service outage – Head Office')
        ->and($query['body'])->toContain("Site: Head Office\r\nURL: https://head-office.example.com")
        ->toContain('Consecutive failed checks: 4')
        ->and($mailto)->not->toContain('+');
});

it('copies our alert contacts picked for the ISP and the site\'s own CCs, each address once', function () {
    $isp = Isp::factory()->create([
        'support_email' => 'support@fibre.co', 'cc_emails' => ['noc@fibre.co', 'Ops@Example.com'],
    ]);
    $isp->outageCcContacts()->attach([
        AlertContact::create(['name' => 'Ops', 'email' => 'ops@example.com', 'is_active' => true])->id,
        AlertContact::create(['name' => 'Anna', 'email' => 'anna@example.com', 'is_active' => true])->id,
        AlertContact::create(['name' => 'Away', 'email' => 'away@example.com', 'is_active' => false])->id,
    ]);
    $site = downSiteOn($isp);
    $site->update(['isp_cc_emails' => ['client@customer.example', 'SUPPORT@fibre.co', 'anna@example.com']]);

    $mailto = app(IspOutageEmailService::class)->mailtoFor($site->fresh());
    parse_str((string) parse_url($mailto, PHP_URL_QUERY), $query);

    expect($query['cc'])->toBe('noc@fibre.co,Ops@Example.com,anna@example.com,client@customer.example');
});

it('falls back to the info address and leaves CC out when there is none', function () {
    $isp = Isp::factory()->create(['support_email' => null, 'info_email' => 'info@fibre.co', 'cc_emails' => null]);

    $mailto = app(IspOutageEmailService::class)->mailtoFor(downSiteOn($isp));

    expect($mailto)->toStartWith('mailto:info%40fibre.co?')->not->toContain('cc=');
});

it('has no outage email when there is no ISP address', function (?array $ispAttributes) {
    $isp = $ispAttributes === null ? null : Isp::factory()->create($ispAttributes);
    $service = app(IspOutageEmailService::class);
    $site = downSiteOn($isp);

    expect($service->mailtoFor($site))->toBeNull()
        ->and($service->linkFor($site))->toBeNull();
})->with([
    'no ISP' => [null],
    'ISP without emails' => [['support_email' => null, 'info_email' => null]],
]);

it('opens the outage email from a signed link without logging in', function () {
    $isp = Isp::factory()->create(['support_email' => 'support@fibre.co']);
    $site = downSiteOn($isp);

    $this->get(app(IspOutageEmailService::class)->linkFor($site))
        ->assertOk()
        ->assertSee('mailto:support%40fibre.co?', false);
});

it('records the opened draft once per outage', function () {
    $isp = Isp::factory()->create(['support_email' => 'support@fibre.co', 'cc_emails' => ['noc@fibre.co']]);
    $site = downSiteOn($isp);
    $site->update(['last_downtime_at' => now()->subMinutes(20)]);
    $link = app(IspOutageEmailService::class)->linkFor($site);

    $this->get($link)->assertOk();
    $this->get($link)->assertOk();

    $draft = IspNotification::sole();

    expect($draft->only(['isp_id', 'monitored_system_id', 'channel', 'status', 'to_email', 'cc', 'subject', 'sent_by_user_id']))->toBe([
        'isp_id' => $isp->id,
        'monitored_system_id' => $site->id,
        'channel' => IspNotification::CHANNEL_MAIL_APP,
        'status' => IspNotification::STATUS_DRAFTED,
        'to_email' => 'support@fibre.co',
        'cc' => ['noc@fibre.co'],
        'subject' => 'Service outage – Head Office',
        'sent_by_user_id' => null,
    ])->and($draft->outage_started_at->equalTo($site->last_downtime_at))->toBeTrue()
        ->and($draft->body)->toContain('Site: Head Office');

    $site->update(['last_downtime_at' => now()]);
    $this->get($link)->assertOk();

    expect(IspNotification::count())->toBe(2);
});

it('records nothing for a refused link or an ISP without an address', function () {
    $site = downSiteOn(Isp::factory()->create(['support_email' => null, 'info_email' => null]));

    $this->get(route(IspOutageEmailService::ROUTE, ['site' => $site->id]))->assertForbidden();
    $this->get(URL::temporarySignedRoute(IspOutageEmailService::ROUTE, now()->addDay(), ['site' => $site->id]))->assertNotFound();

    expect(IspNotification::count())->toBe(0);
});

it('refuses an unsigned or tampered link', function () {
    $isp = Isp::factory()->create(['support_email' => 'support@fibre.co']);
    $site = downSiteOn($isp);
    $other = downSiteOn($isp, 'https://branch.example.com');

    $this->get(route(IspOutageEmailService::ROUTE, ['site' => $site->id]))->assertForbidden();

    $link = app(IspOutageEmailService::class)->linkFor($site);
    $this->get(str_replace("/isp-outage-email/{$site->id}?", "/isp-outage-email/{$other->id}?", $link))->assertForbidden();
});

it('refuses a link once it has expired', function () {
    $isp = Isp::factory()->create(['support_email' => 'support@fibre.co']);
    $link = app(IspOutageEmailService::class)->linkFor(downSiteOn($isp));

    $this->travel(8)->days();

    $this->get($link)->assertForbidden();
});

it('puts an Email ISP link in the Telegram down alert only when the ISP can be emailed', function (?string $supportEmail, bool $expectLink) {
    ConfigService::set('send_monitored_site_notifications', true);
    Mail::fake();
    $this->mock(ScreenshotService::class, fn ($mock) => $mock->shouldReceive('capture')->andReturn(null));

    $sent = null;
    // A plain closure: an arrow function would capture $sent by value.
    $this->partialMock(TelegramService::class, function ($mock) use (&$sent) {
        $mock->shouldReceive('sendMessageByConfig')->once()
            ->andReturnUsing(function ($channel, $message) use (&$sent) {
                $sent = $message;

                return ['success' => true];
            });
    });

    $isp = Isp::factory()->create(['name' => 'Fibre Co', 'support_email' => $supportEmail, 'info_email' => null]);

    app()->call([new SendSiteDownAlertJob(downSiteOn($isp), false, []), 'handle']);

    $linkStart = '[📧 Email Fibre Co]('.URL::to('/isp-outage-email/');

    $expectLink
        ? expect($sent)->toContain($linkStart)
        : expect($sent)->not->toContain('Email Fibre Co');
})->with([
    'ISP with support email' => ['support@fibre.co', true],
    'ISP without email' => [null, false],
]);

it('shows a preview with a Send button while WatchTowerX sends ISP emails, recording no draft', function () {
    ConfigService::set('isp_email_sending', true);
    $isp = Isp::factory()->create(['name' => 'Fibre Co', 'support_email' => 'support@fibre.co', 'cc_emails' => ['noc@fibre.co']]);
    $site = downSiteOn($isp);

    $this->get(app(IspOutageEmailService::class)->linkFor($site))
        ->assertOk()
        ->assertSee('Send email')
        ->assertSee('support@fibre.co')
        ->assertSee('noc@fibre.co')
        ->assertSee('/isp-outage-email/'.$site->id.'/send?', false)
        ->assertSee('mailto:support%40fibre.co?', false);

    expect(IspNotification::count())->toBe(0);
});

it('sends from the signed Send button once per outage', function () {
    Queue::fake();
    ConfigService::set('isp_email_sending', true);
    $site = downSiteOn(Isp::factory()->create(['name' => 'Fibre Co', 'support_email' => 'support@fibre.co']));
    $send = URL::temporarySignedRoute(IspOutageEmailService::SEND_ROUTE, now()->addHour(), ['site' => $site->id]);

    $this->post($send)->assertOk()->assertSee('Sending to Fibre Co');
    $this->post($send)->assertOk()->assertSee('Already emailed');
    $this->get(app(IspOutageEmailService::class)->linkFor($site))->assertOk()->assertDontSee('Send email');

    expect(IspNotification::sole()->only(['channel', 'status', 'sent_by_user_id']))->toBe([
        'channel' => IspNotification::CHANNEL_APP, 'status' => IspNotification::STATUS_QUEUED, 'sent_by_user_id' => null,
    ]);
    Queue::assertPushed(SendIspOutageEmailJob::class, 1);
});

it('refuses an unsigned Send, and a Send while sending is off', function () {
    Queue::fake();
    $site = downSiteOn(Isp::factory()->create(['support_email' => 'support@fibre.co']));

    $this->post(route(IspOutageEmailService::SEND_ROUTE, ['site' => $site->id]))->assertForbidden();
    $this->post(URL::temporarySignedRoute(IspOutageEmailService::SEND_ROUTE, now()->addHour(), ['site' => $site->id]))->assertNotFound();

    Queue::assertNothingPushed();
});
