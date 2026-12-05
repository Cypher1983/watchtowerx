<?php

declare(strict_types=1);

use App\Jobs\SendSiteDownAlertJob;
use App\Models\Isp;
use App\Models\MonitoredSystem;
use App\Services\MonitoredSystemServices\IspOutageEmailService;
use App\Services\ScreenshotService;
use App\Services\SystemServices\ConfigService;
use App\Services\TelegramService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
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

    $linkStart = '[📧 Email Fibre Co about this outage]('.URL::to('/isp-outage-email/');

    $expectLink
        ? expect($sent)->toContain($linkStart)
        : expect($sent)->not->toContain('Email Fibre Co');
})->with([
    'ISP with support email' => ['support@fibre.co', true],
    'ISP without email' => [null, false],
]);
