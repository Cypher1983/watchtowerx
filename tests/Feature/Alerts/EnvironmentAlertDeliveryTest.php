<?php

declare(strict_types=1);

use App\Jobs\SendBeaconSilentAlertJob;
use App\Jobs\SendResourceThresholdAlertJob;
use App\Jobs\SendServerCronJobAlertJob;
use App\Jobs\SendServerDownAlertJob;
use App\Jobs\SendSiteDownAlertJob;
use App\Jobs\SendSiteUpAlertJob;
use App\Mail\SiteDownAlert;
use App\Models\Alert;
use App\Models\EnvironmentAlertPolicy;
use App\Models\MonitoredSystem;
use App\Models\Server;
use App\Services\MonitoredSystemServices\AlertPolicy;
use App\Services\MonitoredSystemServices\UrlMonitorService;
use App\Services\ScreenshotService;
use App\Services\SystemServices\ConfigService;
use App\Services\TelegramService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    ConfigService::set('send_monitored_site_email', true);
    ConfigService::set('send_monitored_site_notifications', true);
    AlertPolicy::clearCache();
    Mail::fake();
    $this->mock(ScreenshotService::class, fn ($mock) => $mock->shouldReceive('capture')->andReturn(null));

    $this->messages = [];
    $this->partialMock(TelegramService::class, fn ($mock) => $mock
        ->shouldReceive('sendMessageByConfig')
        ->andReturnUsing(function ($config, string $message) {
            $this->messages[] = $message;

            return ['success' => true];
        }));

    $this->system = fn (string $environment, array $attributes = []) => MonitoredSystem::factory()->create($attributes + [
        'env_type' => $environment, 'is_active' => true, 'http_online' => false, 'beacon_online' => false,
        'http_checks_enabled' => false, 'beacon_alerts_enabled' => true, 'resource_alert_thresholds' => [90],
    ]);
});

it('records a staging alert but keeps it off Telegram', function (string $job) {
    $system = ($this->system)('Staging');

    dispatch_sync(match ($job) {
        SendSiteDownAlertJob::class => new SendSiteDownAlertJob($system, false, ['ops@example.com']),
        SendSiteUpAlertJob::class => new SendSiteUpAlertJob($system, 120, 200, ['ops@example.com']),
        SendBeaconSilentAlertJob::class => new SendBeaconSilentAlertJob($system, false, ['ops@example.com'], 2),
        SendResourceThresholdAlertJob::class => new SendResourceThresholdAlertJob($system, ['cpu' => 95, 'ram' => 10, 'disk' => 10]),
    });

    expect($this->messages)->toBe([])
        ->and(Alert::where('system_id', $system->id)->exists())->toBeTrue();
})->with([
    'site down' => SendSiteDownAlertJob::class,
    'site up' => SendSiteUpAlertJob::class,
    'beacon silent' => SendBeaconSilentAlertJob::class,
    'resources' => SendResourceThresholdAlertJob::class,
]);

it('still emails a staging site down', function () {
    dispatch_sync(new SendSiteDownAlertJob(($this->system)('Staging'), false, ['ops@example.com']));

    Mail::assertSent(SiteDownAlert::class, 1);
});

it('sends a staging alert to Telegram, tagged, once the policy allows it', function () {
    EnvironmentAlertPolicy::updateOrCreate(['environment' => 'Staging'], ['telegram' => true, 'email' => true, 'sound' => false]);
    AlertPolicy::clearCache();

    dispatch_sync(new SendSiteDownAlertJob(($this->system)('Staging'), false, []));

    expect($this->messages)->toHaveCount(1)
        ->and($this->messages[0])->toStartWith("*\[Staging\]*\n");
});

it('keeps production alerts as they were', function () {
    dispatch_sync(new SendSiteDownAlertJob(($this->system)('Production'), false, ['ops@example.com']));

    expect($this->messages)->toHaveCount(1)
        ->and($this->messages[0])->not->toContain('Staging');
    Mail::assertSent(SiteDownAlert::class, 1);
});

it('lists only the apps whose environment uses Telegram in a server cron job alert', function () {
    $host = Server::factory()->create(['name' => 'web-01']);
    $live = ($this->system)('Production', ['name' => 'Shop', 'server_id' => $host->id]);
    $test = ($this->system)('Staging', ['name' => 'Shop Staging', 'server_id' => $host->id]);

    foreach ([$live, $test] as $system) {
        $system->cronJobs()->create(['name' => 'backup', 'status' => 'failed', 'started_at' => '2026-12-09 02:00:00', 'last_reported_at' => now()]);
    }

    dispatch_sync(new SendServerCronJobAlertJob($host->id));

    expect($this->messages)->toHaveCount(1)
        ->and($this->messages[0])->toContain('\(Shop\)')
        ->and(Alert::where('system_id', $test->id)->exists())->toBeTrue();
});

it('never combines sites of different environments into one down alert', function () {
    Queue::fake();
    $host = Server::factory()->create();
    foreach (['Production', 'Production', 'Staging'] as $i => $environment) {
        MonitoredSystem::factory()->create([
            'url' => 'https://93.184.216.'.(40 + $i), 'type' => 'Website', 'is_active' => true, 'http_checks_enabled' => true,
            'enable_beaconx_monitoring' => false, 'http_online' => true, 'is_online' => true, 'status' => 'Up',
            'consecutive_failures' => 0, 'server_id' => $host->id, 'env_type' => $environment,
        ]);
    }
    Http::fake(['93.184.216.*' => Http::response('', 404)]);

    app(UrlMonitorService::class)->monitorAllSites();
    app(UrlMonitorService::class)->monitorAllSites();

    Queue::assertPushed(SendServerDownAlertJob::class, 1);
    Queue::assertPushed(SendSiteDownAlertJob::class, 1);
});
