<?php

declare(strict_types=1);

use App\Jobs\SendBeaconSilentAlertJob;
use App\Jobs\SendResourceThresholdAlertJob;
use App\Jobs\SendServerDownAlertJob;
use App\Jobs\SendServerUpAlertJob;
use App\Jobs\SendSiteDownAlertJob;
use App\Jobs\SendSiteUpAlertJob;
use App\Models\Alert;
use App\Models\MonitoredSystem;
use App\Services\ScreenshotService;
use App\Services\SystemServices\ConfigService;
use App\Services\TelegramService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

beforeEach(function () {
    ConfigService::set('send_monitored_site_email', true);
    ConfigService::set('send_monitored_site_notifications', true);
});

it('still sends the Telegram alert and records it when email fails', function (string $job) {
    $system = MonitoredSystem::factory()->create([
        'is_active' => true, 'http_online' => false, 'beacon_online' => false,
        'http_checks_enabled' => false,
    ]);

    Mail::shouldReceive('to')->once()->andThrow(new RuntimeException('SMTP server unavailable'));
    $this->mock(ScreenshotService::class, fn ($mock) => $mock->shouldReceive('capture')->andReturn(null));
    $this->partialMock(TelegramService::class, fn ($mock) => $mock
        ->shouldReceive('sendMessageByConfig')->once()->andReturn(['success' => true]));

    dispatch_sync(match ($job) {
        SendSiteDownAlertJob::class => new SendSiteDownAlertJob($system, false, ['ops@example.com']),
        SendSiteUpAlertJob::class => new SendSiteUpAlertJob($system, 120, 200, ['ops@example.com']),
        SendBeaconSilentAlertJob::class => new SendBeaconSilentAlertJob($system, false, ['ops@example.com'], 2),
    });

    expect(Alert::where('system_id', $system->id)->count())->toBe(1);
})->with([
    'site down' => SendSiteDownAlertJob::class,
    'site up' => SendSiteUpAlertJob::class,
    'beacon silent' => SendBeaconSilentAlertJob::class,
]);

it('gives every alert job time to finish before the queue hands it to another worker', function () {
    $longestTimeout = collect([
        SendSiteDownAlertJob::class,
        SendSiteUpAlertJob::class,
        SendBeaconSilentAlertJob::class,
        SendResourceThresholdAlertJob::class,
        SendServerDownAlertJob::class,
        SendServerUpAlertJob::class,
    ])->max(fn (string $job) => (new ReflectionClass($job))->getProperty('timeout')->getDefaultValue());

    expect(config('queue.connections.database.retry_after'))->toBeGreaterThan($longestTimeout);
});

it('records the alert even when Telegram notifications are off', function (string $job) {
    ConfigService::set('send_monitored_site_notifications', false);
    Mail::fake();
    $system = MonitoredSystem::factory()->create([
        'is_active' => true, 'http_online' => false, 'beacon_online' => false, 'http_checks_enabled' => false,
    ]);
    $this->partialMock(TelegramService::class, fn ($mock) => $mock->shouldNotReceive('sendMessageByConfig'));

    dispatch_sync(match ($job) {
        SendSiteDownAlertJob::class => new SendSiteDownAlertJob($system, false, ['ops@example.com']),
        SendSiteUpAlertJob::class => new SendSiteUpAlertJob($system, 120, 200, ['ops@example.com']),
        SendBeaconSilentAlertJob::class => new SendBeaconSilentAlertJob($system, false, ['ops@example.com'], 2),
    });

    expect(Alert::where('system_id', $system->id)->sole()->message)->not->toContain('Telegram delivery failed');
})->with([
    'site down' => SendSiteDownAlertJob::class,
    'site up' => SendSiteUpAlertJob::class,
    'beacon silent' => SendBeaconSilentAlertJob::class,
]);
