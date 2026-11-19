<?php

declare(strict_types=1);

use App\Jobs\SendBeaconSilentAlertJob;
use App\Jobs\SendSiteDownAlertJob;
use App\Mail\SiteDownAlert;
use App\Models\MonitoredSystem;
use App\Services\SystemServices\ConfigService;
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
