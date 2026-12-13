<?php

declare(strict_types=1);

use App\Jobs\SendServerUpAlertJob;
use App\Jobs\SendSiteUpAlertJob;
use App\Mail\SiteUpAlert;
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

function downSite(string $url, array $attributes = []): MonitoredSystem
{
    return MonitoredSystem::factory()->create($attributes + [
        'url' => $url, 'type' => 'Website', 'is_active' => true, 'http_checks_enabled' => true,
        'enable_beaconx_monitoring' => false, 'http_online' => false, 'is_online' => false,
        'status' => 'Down', 'consecutive_failures' => 2, 'last_alert_sent_at' => now()->subMinutes(5),
    ]);
}

function upSitesOf(SendServerUpAlertJob $job): array
{
    return (fn () => $this->sites)->call($job)->pluck('id')->sort()->values()->all();
}

beforeEach(fn () => Queue::fake());

it('combines recovery alerts for sites on the same server', function () {
    $server = Server::factory()->create(['name' => 'web-01']);
    $a = downSite('https://93.184.216.34', ['server_id' => $server->id]);
    $b = downSite('https://93.184.216.35', ['server_id' => $server->id]);
    $alone = downSite('https://93.184.216.39');
    Http::fake(['93.184.216.*' => Http::response('', 200)]);

    app(UrlMonitorService::class)->monitorAllSites();

    Queue::assertPushed(SendServerUpAlertJob::class, 1);
    Queue::assertPushed(SendServerUpAlertJob::class, fn ($job) => upSitesOf($job) === [$a->id, $b->id]);
    Queue::assertPushed(SendSiteUpAlertJob::class, fn ($job) => (fn () => $this->site)->call($job)->is($alone));
    expect($a->fresh()->http_online)->toBeTrue();
});

it('lists the sites still up, notes any other signal still down, and records each', function () {
    ConfigService::set('send_monitored_site_notifications', true);
    ConfigService::set('send_monitored_site_email', true);
    Mail::fake();
    $shop = downSite('https://93.184.216.34', ['name' => 'Shop', 'http_online' => true, 'is_online' => true]);
    $blog = downSite('https://93.184.216.35', [
        'name' => 'Blog', 'http_online' => true, 'enable_beaconx_monitoring' => true, 'beacon_online' => false, 'is_online' => false,
    ]);
    $wiki = downSite('https://93.184.216.38', ['name' => 'Wiki']); // went down again meanwhile

    $this->partialMock(TelegramService::class, fn ($mock) => $mock
        ->shouldReceive('sendMessageByConfig')->once()
        ->withArgs(fn ($config, $message) => str_contains($message, 'web\\-01: both sites back UP')
            && str_contains($message, 'Shop') && str_contains($message, 'HTTP 200 in 120 ms')
            && str_contains($message, 'Blog') && str_contains($message, 'beacon silent')
            && ! str_contains($message, 'Wiki'))
        ->andReturn(['success' => true]));

    $sites = new Collection([$shop, $blog, $wiki]);
    $checks = $sites->mapWithKeys(fn ($site) => [$site->id => ['response_time' => 120.4, 'status_code' => 200]])->all();
    $recipients = $sites->mapWithKeys(fn ($site) => [$site->id => ["ops{$site->id}@example.com"]])->all();

    // Queue::fake() is active, so run the job directly rather than via dispatch_sync().
    app()->call([new SendServerUpAlertJob($sites, $checks, $recipients, 'web-01'), 'handle']);

    Mail::assertSent(SiteUpAlert::class, 2);
    expect(Alert::whereIn('system_id', [$shop->id, $blog->id])->where('alert_type', 'Info')->count())->toBe(2)
        ->and(Alert::where('system_id', $wiki->id)->exists())->toBeFalse();
});
