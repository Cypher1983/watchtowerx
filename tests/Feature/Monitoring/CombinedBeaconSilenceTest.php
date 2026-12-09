<?php

declare(strict_types=1);

use App\Jobs\SendBeaconSilentAlertJob;
use App\Jobs\SendServerBeaconSilentAlertJob;
use App\Mail\SiteDownAlert;
use App\Models\Alert;
use App\Models\MonitoredSystem;
use App\Models\Server;
use App\Services\SystemServices\ConfigService;
use App\Services\TelegramService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

function reportingApp(string $name, array $attributes = []): MonitoredSystem
{
    return MonitoredSystem::factory()->create($attributes + [
        'name' => $name, 'is_active' => true, 'is_online' => true, 'status' => 'Up',
        'enable_beaconx_monitoring' => true, 'enable_cron_monitoring' => false, 'http_checks_enabled' => false,
        'beacon_alerts_enabled' => true, 'beacon_online' => true, 'beacon_silence_threshold_minutes' => 5,
        'last_beacon_at' => now(),
    ]);
}

/** Two heartbeat checks past the threshold: the second confirms the silence. */
function confirmSilence(): void
{
    test()->travel(6)->minutes();
    test()->artisan('app:check-heartbeats')->assertSuccessful();
    test()->travel(2)->minutes();
    test()->artisan('app:check-heartbeats')->assertSuccessful();
}

function systemsOf(SendServerBeaconSilentAlertJob $job): array
{
    return (fn () => $this->systems)->call($job)->pluck('id')->sort()->values()->all();
}

it('sends one alert for apps on the same server that fall silent together', function () {
    Queue::fake();
    $server = Server::factory()->create(['name' => 'web-01']);
    $a = reportingApp('Shop', ['server_id' => $server->id]);
    $b = reportingApp('Blog', ['server_id' => $server->id]);

    confirmSilence();

    Queue::assertPushed(SendServerBeaconSilentAlertJob::class, 1);
    Queue::assertPushed(SendServerBeaconSilentAlertJob::class, fn ($job) => systemsOf($job) === [$a->id, $b->id]);
    Queue::assertNotPushed(SendBeaconSilentAlertJob::class);
});

it('keeps apps without an assigned server, or on different servers, separate', function () {
    Queue::fake();
    reportingApp('Shop', ['server_id' => Server::factory()->create()->id]);
    reportingApp('Blog', ['server_id' => Server::factory()->create()->id]);
    reportingApp('Wiki');

    confirmSilence();

    Queue::assertPushed(SendBeaconSilentAlertJob::class, 3);
    Queue::assertNotPushed(SendServerBeaconSilentAlertJob::class);
});

it('sends one Telegram message, and an email and alert row per app', function () {
    Mail::fake();
    ConfigService::set('send_monitored_site_notifications', true);
    ConfigService::set('send_monitored_site_email', true);
    $messages = [];
    $this->partialMock(TelegramService::class, function ($mock) use (&$messages) {
        $mock->shouldReceive('sendMessageByConfig')->andReturnUsing(function ($config, string $message) use (&$messages) {
            $messages[] = $message;

            return ['success' => true];
        });
    });

    $server = Server::factory()->create(['name' => 'web-01']);
    $a = reportingApp('Shop', ['server_id' => $server->id, 'beacon_online' => false]);
    $b = reportingApp('Blog', ['server_id' => $server->id, 'beacon_online' => false]);

    dispatch_sync(new SendServerBeaconSilentAlertJob(
        new Collection([$a, $b]), false, [$a->id => ['shop@example.com'], $b->id => ['blog@example.com']], [$a->id => 2, $b->id => 2], 'web-01',
    ));

    expect($messages)->toHaveCount(1)
        ->and($messages[0])->toContain('Server Silent')
        ->and($messages[0])->toContain('Shop')
        ->and($messages[0])->toContain('Blog')
        ->and(Alert::whereIn('system_id', [$a->id, $b->id])->pluck('message')->all())
        ->toBe([
            'Beacon silent — 2 missed heartbeat checks (every beacon on web-01 silent)',
            'Beacon silent — 2 missed heartbeat checks (every beacon on web-01 silent)',
        ]);
    Mail::assertSent(SiteDownAlert::class, 2);
});

it('says how many apps still report when only some fell silent', function () {
    ConfigService::set('send_monitored_site_notifications', true);
    $this->partialMock(TelegramService::class, fn ($mock) => $mock
        ->shouldReceive('sendMessageByConfig')->andReturn(['success' => true]));

    $server = Server::factory()->create(['name' => 'web-01']);
    $a = reportingApp('Shop', ['server_id' => $server->id, 'beacon_online' => false]);
    $b = reportingApp('Blog', ['server_id' => $server->id, 'beacon_online' => false]);
    reportingApp('Wiki', ['server_id' => $server->id]);

    dispatch_sync(new SendServerBeaconSilentAlertJob(new Collection([$a, $b]), false, [], [], 'web-01'));

    expect(Alert::where('system_id', $a->id)->value('message'))
        ->toBe('Beacon silent — 0 missed heartbeat checks (2 beacons silent on web-01; 1 still reporting)');
});

it('falls back to the single-app alert when only one app is still silent', function () {
    $server = Server::factory()->create();
    $a = reportingApp('Shop', ['server_id' => $server->id, 'beacon_online' => false]);
    $b = reportingApp('Blog', ['server_id' => $server->id, 'beacon_online' => true]);

    dispatch_sync(new SendServerBeaconSilentAlertJob(new Collection([$a, $b]), false, [], [$a->id => 3], 'web-01'));

    expect(Alert::where('system_id', $b->id)->exists())->toBeFalse()
        ->and(Alert::where('system_id', $a->id)->value('message'))->toStartWith('Beacon silent — 3 missed heartbeat checks');
});
