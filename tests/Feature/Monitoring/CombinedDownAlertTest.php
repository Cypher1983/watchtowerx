<?php

declare(strict_types=1);

use App\Jobs\SendServerDownAlertJob;
use App\Jobs\SendSiteDownAlertJob;
use App\Mail\SiteDownAlert;
use App\Models\Alert;
use App\Models\MonitoredSystem;
use App\Models\Server;
use App\Services\MonitoredSystemServices\UrlMonitorService;
use App\Services\SystemServices\ConfigService;
use App\Services\TelegramService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

function upSite(string $url, array $attributes = []): MonitoredSystem
{
    return MonitoredSystem::factory()->create($attributes + [
        'url' => $url, 'type' => 'Website', 'is_active' => true, 'http_checks_enabled' => true,
        'enable_beaconx_monitoring' => false, 'http_online' => true, 'is_online' => true,
        'status' => 'Up', 'consecutive_failures' => 0, 'last_alert_sent_at' => null,
    ]);
}

/** Two full monitoring runs: the first failure is transient, the second confirms it. */
function twoFailingRuns(): void
{
    app(UrlMonitorService::class)->monitorAllSites();
    app(UrlMonitorService::class)->monitorAllSites();
}

function sitesOf(SendServerDownAlertJob $job): array
{
    return (fn () => $this->sites)->call($job)->pluck('id')->sort()->values()->all();
}

beforeEach(fn () => Queue::fake());

it('combines down alerts for sites assigned to the same server', function () {
    $server = Server::factory()->create(['name' => 'web-01']);
    $a = upSite('https://93.184.216.34', ['server_id' => $server->id]);
    $b = upSite('https://93.184.216.35', ['server_id' => $server->id]);
    Http::fake(['93.184.216.*' => Http::response('', 404)]);

    twoFailingRuns();

    Queue::assertPushed(SendServerDownAlertJob::class, 1);
    Queue::assertPushed(SendServerDownAlertJob::class, fn ($job) => sitesOf($job) === [$a->id, $b->id]);
    Queue::assertNotPushed(SendSiteDownAlertJob::class);
});

it('groups unassigned sites by the address they resolve to and keeps lone sites separate', function () {
    $a = upSite('https://93.184.216.36/shop');
    $b = upSite('https://93.184.216.36/blog');
    upSite('https://93.184.216.37');
    Http::fake(['93.184.216.*' => Http::response('', 404)]);

    twoFailingRuns();

    Queue::assertPushed(SendServerDownAlertJob::class, fn ($job) => sitesOf($job) === [$a->id, $b->id]);
    Queue::assertPushed(SendSiteDownAlertJob::class, 1);
    expect($a->fresh()->resolved_ip)->toBe('93.184.216.36');
});

it('sends one Telegram message listing the sites still down, with an email and history row each', function () {
    ConfigService::set('send_monitored_site_notifications', true);
    ConfigService::set('send_monitored_site_email', true);
    Mail::fake();
    $down = collect([
        upSite('https://93.184.216.34', ['name' => 'Shop', 'http_online' => false, 'last_error' => 'Server Error (HTTP 502)']),
        upSite('https://93.184.216.35', ['name' => 'Blog', 'http_online' => false]),
    ]);
    $recovered = upSite('https://93.184.216.38', ['name' => 'Wiki', 'http_online' => true]);

    $this->partialMock(TelegramService::class, fn ($mock) => $mock
        ->shouldReceive('sendMessageByConfig')->once()
        ->withArgs(fn ($config, $message) => str_contains($message, 'web\\-01: both sites DOWN')
            && str_contains($message, 'Shop') && str_contains($message, 'Blog')
            && str_contains($message, 'HTTP 502') && ! str_contains($message, 'Wiki'))
        ->andReturn(['success' => true]));

    $sites = new Collection([...$down->all(), $recovered]);
    $recipients = $sites->mapWithKeys(fn ($site) => [$site->id => ["ops{$site->id}@example.com"]])->all();
    // Queue::fake() is active, so run the job directly rather than via dispatch_sync().
    app()->call([new SendServerDownAlertJob($sites, false, $recipients, 'web-01'), 'handle']);

    Mail::assertSent(SiteDownAlert::class, 2);
    expect(Alert::whereIn('system_id', $down->pluck('id'))->count())->toBe(2)
        ->and(Alert::where('system_id', $recovered->id)->exists())->toBeFalse();
});
