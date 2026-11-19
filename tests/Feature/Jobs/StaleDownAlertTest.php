<?php

declare(strict_types=1);

use App\Jobs\SendBeaconSilentAlertJob;
use App\Jobs\SendSiteDownAlertJob;
use App\Jobs\SendSiteUpAlertJob;
use App\Mail\SiteDownAlert;
use App\Models\MonitoredSystem;
use App\Services\ScreenshotService;
use App\Services\SystemServices\ConfigService;
use App\Services\TelegramService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

beforeEach(function () {
    Mail::fake();
    ConfigService::set('send_monitored_site_email', true);
    ConfigService::set('send_monitored_site_notifications', false);
});

it('skips an HTTP down alert when the site recovered before the job ran', function () {
    $site = MonitoredSystem::factory()->create(['is_active' => true, 'http_online' => true]);

    dispatch_sync(new SendSiteDownAlertJob($site, false, ['ops@example.com']));

    Mail::assertNothingSent();
});

it('sends an HTTP down alert while the site is still down', function () {
    $site = MonitoredSystem::factory()->create(['is_active' => true, 'http_online' => false]);

    dispatch_sync(new SendSiteDownAlertJob($site, false, ['ops@example.com']));

    Mail::assertSent(SiteDownAlert::class);
});

it('skips a beacon silent alert when the agent reported again before the job ran', function () {
    $server = MonitoredSystem::factory()->create(['is_active' => true, 'beacon_online' => true]);

    dispatch_sync(new SendBeaconSilentAlertJob($server, false, ['ops@example.com'], 2));

    Mail::assertNothingSent();
});

it('sends a beacon silent alert while the beacon is still silent', function () {
    $server = MonitoredSystem::factory()->create(['is_active' => true, 'beacon_online' => false]);

    dispatch_sync(new SendBeaconSilentAlertJob($server, false, ['ops@example.com'], 2));

    Mail::assertSent(SiteDownAlert::class);
});

it('says the system is still down when an up alert fires while another signal is down', function () {
    ConfigService::set('send_monitored_site_notifications', true);
    $site = MonitoredSystem::factory()->create([
        'is_active' => true, 'http_online' => true, 'beacon_online' => false, 'is_online' => false,
    ]);

    $this->partialMock(TelegramService::class, fn ($mock) => $mock
        ->shouldReceive('sendMessageByConfig')->once()
        ->withArgs(fn ($config, $message) => str_contains($message, 'Down \(beacon silent\)')
            && str_contains($message, 'still down'))
        ->andReturn(['success' => true]));
    $this->mock(ScreenshotService::class, fn ($mock) => $mock->shouldReceive('capture')->andReturn(null));

    dispatch_sync(new SendSiteUpAlertJob($site, 120, 200, []));
});

it('does not probe a private URL from the beacon silent alert', function () {
    ConfigService::set('send_monitored_site_notifications', true);
    $server = MonitoredSystem::factory()->create([
        'is_active' => true, 'beacon_online' => false, 'http_checks_enabled' => true,
        'url' => 'http://169.254.169.254/latest/meta-data',
    ]);

    // preventStrayRequests() would throw if the job tried to fetch the URL.
    $this->partialMock(TelegramService::class, fn ($mock) => $mock
        ->shouldReceive('sendMessageByConfig')->once()
        ->withArgs(fn ($config, $message) => str_contains($message, 'Not probed'))
        ->andReturn(['success' => true]));

    dispatch_sync(new SendBeaconSilentAlertJob($server, false, [], 2));
});
