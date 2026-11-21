<?php

declare(strict_types=1);

use App\Jobs\SendServerDownAlertJob;
use App\Jobs\SendServerUpAlertJob;
use App\Models\Alert;
use App\Models\MonitoredSystem;
use App\Models\Server;
use App\Services\SystemServices\ConfigService;
use App\Services\TelegramService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function siteOnServer(Server $server, string $name, bool $online): MonitoredSystem
{
    return MonitoredSystem::factory()->create([
        'name' => $name, 'server_id' => $server->id, 'type' => 'Website', 'is_active' => true,
        'http_checks_enabled' => true, 'enable_beaconx_monitoring' => false,
        'http_online' => $online, 'is_online' => $online, 'status' => $online ? 'Up' : 'Down',
    ]);
}

/** Runs the job and returns the Telegram message it sent. */
function telegramMessageOf(object $job): string
{
    $sent = null;
    test()->partialMock(TelegramService::class, function ($mock) use (&$sent) {
        $mock->shouldReceive('sendMessageByConfig')->once()
            ->andReturnUsing(function ($config, $message) use (&$sent) {
                $sent = $message;

                return ['success' => true];
            });
    });

    // Run the job directly; queued dispatch would not execute it in a test.
    app()->call([$job, 'handle']);

    return (string) $sent;
}

function downJob(Collection $sites): SendServerDownAlertJob
{
    return new SendServerDownAlertJob($sites, false, [], 'web-01');
}

function upJob(Collection $sites): SendServerUpAlertJob
{
    $checks = $sites->mapWithKeys(fn ($site) => [$site->id => ['response_time' => 100.0, 'status_code' => 200]])->all();

    return new SendServerUpAlertJob($sites, $checks, [], 'web-01');
}

beforeEach(fn () => ConfigService::set('send_monitored_site_notifications', true));

it('calls it a server outage when every site on the server is down', function () {
    $server = Server::factory()->create();
    $sites = new Collection([siteOnServer($server, 'Shop', false), siteOnServer($server, 'Blog', false)]);

    $message = telegramMessageOf(downJob($sites));

    expect($message)->toContain('Server Down Alert')->toContain('All sites on web\\-01 are down')
        ->and(Alert::where('system_id', $sites->first()->id)->value('message'))->toContain('all sites on web-01 down');
});

it('calls it a sites outage when other sites on the server are still up', function () {
    $server = Server::factory()->create();
    $sites = new Collection([siteOnServer($server, 'Shop', false), siteOnServer($server, 'Blog', false)]);
    siteOnServer($server, 'Wiki', true);

    $message = telegramMessageOf(downJob($sites));

    expect($message)->toContain('Sites Down Alert')->not->toContain('Server Down')
        ->toContain('2 sites on web\\-01 are down, 1 still up')
        ->and(Alert::where('system_id', $sites->first()->id)->value('message'))->toContain('1 still up');
});

it('calls it a server recovery when every site on the server is back', function () {
    $server = Server::factory()->create();
    $sites = new Collection([siteOnServer($server, 'Shop', true), siteOnServer($server, 'Blog', true)]);

    $message = telegramMessageOf(upJob($sites));

    expect($message)->toContain('Server Back Online')->toContain('All sites on web\\-01 are back online')
        ->not->toContain('Still down');
});

it('calls it a sites recovery and lists the sites still down when the server has not fully recovered', function () {
    $server = Server::factory()->create();
    $sites = new Collection([siteOnServer($server, 'Shop', true), siteOnServer($server, 'Blog', true)]);
    siteOnServer($server, 'Wiki', false);

    $message = telegramMessageOf(upJob($sites));

    expect($message)->toContain('Sites Back Online')->not->toContain('Server Back Online')
        ->toContain('2 sites on web\\-01 are back online')
        ->toContain('Still down*: Wiki')
        ->and(Alert::where('system_id', $sites->first()->id)->value('message'))->toContain('1 still down');
});
