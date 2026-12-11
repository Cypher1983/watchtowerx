<?php

declare(strict_types=1);

use App\Jobs\SendSiteDownAlertJob;
use App\Jobs\SendSiteUpAlertJob;
use App\Models\MonitoredSystem;
use App\Services\MonitoredSystemServices\UrlMonitorService;
use App\Services\Resolv\ResolvOutageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    Queue::fake();
    $this->site = fn (array $attributes = []) => MonitoredSystem::factory()->create($attributes + [
        'url' => 'https://93.184.216.34', 'type' => 'Website', 'is_active' => true, 'http_checks_enabled' => true,
        'enable_beaconx_monitoring' => false, 'http_online' => true, 'is_online' => true,
        'status' => 'Up', 'consecutive_failures' => 0, 'last_alert_sent_at' => null,
        'maintenance_suppress_alerts' => true, 'maintenance_suppress_status_flips' => false,
    ]);
    $this->run = fn () => app(UrlMonitorService::class)->monitorAllSites();
});

/** A site that went down inside a window that muted its alert, as the monitor leaves it. */
function downInWindow(array $window): array
{
    return [
        'http_online' => false, 'is_online' => false, 'status' => 'Down', 'consecutive_failures' => 6,
        'maintenance_starts_at' => $window[0], 'maintenance_ends_at' => $window[1],
    ];
}

it('keeps the down alert muted while the window runs', function () {
    ($this->site)(downInWindow([now()->subMinutes(10), now()->addMinutes(10)]));
    Http::fake(['93.184.216.*' => Http::response('', 503)]);

    ($this->run)();

    Queue::assertNotPushed(SendSiteDownAlertJob::class);
});

it('alerts an outage that outlasts the window', function () {
    $site = ($this->site)(downInWindow([now()->subMinutes(30), now()->subMinute()]));
    $this->mock(ResolvOutageService::class)->shouldReceive('outageConfirmed')->once();
    Http::fake(['93.184.216.*' => Http::response('', 503)]);

    ($this->run)();

    Queue::assertPushed(SendSiteDownAlertJob::class, 1);
    Queue::assertPushed(SendSiteDownAlertJob::class, fn ($job) => (fn () => $this->isReminder)->call($job) === false);
    expect($site->fresh()->last_alert_sent_at)->not->toBeNull();
});

it('sends that alert once, then only the usual reminders', function () {
    ($this->site)(downInWindow([now()->subMinutes(30), now()->subMinute()]));
    Http::fake(['93.184.216.*' => Http::response('', 503)]);

    ($this->run)();
    ($this->run)();

    Queue::assertPushed(SendSiteDownAlertJob::class, 1);
});

it('sends no recovery for an outage the window kept quiet', function () {
    $site = ($this->site)(downInWindow([now()->subMinutes(10), now()->addMinutes(10)]));
    $this->mock(ResolvOutageService::class)->shouldNotReceive('outageRecovered');
    Http::fake(['93.184.216.*' => Http::response('', 200)]);

    ($this->run)();

    Queue::assertNotPushed(SendSiteUpAlertJob::class);
    expect($site->fresh()->http_online)->toBeTrue();
});

it('still announces the recovery of an outage alerted before the window', function () {
    ($this->site)([...downInWindow([now()->subMinutes(10), now()->addMinutes(10)]), 'last_alert_sent_at' => now()->subMinutes(20)]);
    $this->mock(ResolvOutageService::class)->shouldReceive('outageRecovered')->once();
    Http::fake(['93.184.216.*' => Http::response('', 200)]);

    ($this->run)();

    Queue::assertPushed(SendSiteUpAlertJob::class, 1);
});

it('announces the recovery of an alerted outage with no window', function () {
    $site = ($this->site)([...downInWindow([null, null]), 'last_alert_sent_at' => now()->subMinutes(5)]);
    Http::fake(['93.184.216.*' => Http::response('', 200)]);

    ($this->run)();

    Queue::assertPushed(SendSiteUpAlertJob::class, 1);
    expect($site->fresh()->last_alert_sent_at)->toBeNull();
});
