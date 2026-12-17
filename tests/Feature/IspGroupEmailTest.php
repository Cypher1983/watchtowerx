<?php

declare(strict_types=1);

use App\Jobs\SendIspOutageEmailJob;
use App\Models\Isp;
use App\Models\MonitoredSystem;
use App\Models\Server;
use App\Services\MonitoredSystemServices\IspOutageEmailService;
use App\Services\SystemServices\ConfigService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

/**
 * @return array{0: Isp, 1: Collection<int, MonitoredSystem>}
 */
function ispWithDownSites(int $count = 3, ?Server $server = null): array
{
    $isp = Isp::factory()->create(['name' => 'Fibre Co', 'support_email' => 'support@fibre.co', 'cc_emails' => ['noc@fibre.co']]);
    $server ??= Server::factory()->create(['name' => 'web-01']);
    $sites = new Collection;

    foreach (range(1, $count) as $i) {
        $sites->push(MonitoredSystem::factory()->create([
            'name' => 'Site '.$i, 'url' => "https://site{$i}.example.com", 'isp_id' => $isp->id, 'server_id' => $server->id,
            'is_active' => true, 'http_online' => false, 'last_downtime_at' => now()->subMinutes(30 - $i)->startOfSecond(),
            'isp_cc_emails' => $i === 1 ? ['ops@example.com', 'NOC@fibre.co'] : null,
        ]));
    }

    return [$isp, $sites->load(['isp', 'server'])];
}

it('writes one email listing every site of the ISP on the server', function () {
    [$isp, $sites] = ispWithDownSites();

    $email = app(IspOutageEmailService::class)->previewForSites($isp, $sites);

    expect($email['to'])->toBe('support@fibre.co')
        ->and($email['cc'])->toBe(['noc@fibre.co', 'ops@example.com'])
        ->and($email['subject'])->toBe('Service outage – 3 sites on web-01')
        ->and($email['body'])->toContain('outage on 3 services carried by your network, all on our server web-01:')
        ->and($email['body'])->toContain("Site: Site 1\r\nURL: https://site1.example.com")
        ->and($email['body'])->toContain("Site: Site 3\r\nURL: https://site3.example.com");
});

it('names up to three sites in the subject when they share no server', function () {
    [$isp, $sites] = ispWithDownSites(2);
    $sites->last()->update(['server_id' => null]);

    expect(app(IspOutageEmailService::class)->previewForSites($isp, $sites->fresh(['isp', 'server']))['subject'])
        ->toBe('Service outage – Site 1 and Site 2');
});

it('sends the grouped email once, recording every site with its outage', function () {
    Queue::fake();
    ConfigService::set('isp_email_sending', true);
    [$isp, $sites] = ispWithDownSites();
    $service = app(IspOutageEmailService::class);

    $first = $service->queueSendFor($isp, $sites, null);
    $again = $service->queueSendFor($isp, $sites, null);

    expect($first->wasRecentlyCreated)->toBeTrue()
        ->and($again->is($first))->toBeTrue()
        ->and($first->monitored_system_id)->toBeNull()
        ->and($first->server_id)->toBe($sites->first()->server_id)
        ->and($first->outage_started_at->equalTo($sites->first()->last_downtime_at))->toBeTrue()
        ->and($first->sites()->pluck('monitored_systems.id')->sort()->values()->all())->toBe($sites->pluck('id')->all())
        ->and($service->sentFor($sites->last())->is($first))->toBeTrue();
    Queue::assertPushed(SendIspOutageEmailJob::class, 1);
});

it('leaves out sites already emailed about their outage', function () {
    Queue::fake();
    ConfigService::set('isp_email_sending', true);
    [$isp, $sites] = ispWithDownSites();
    $service = app(IspOutageEmailService::class);

    $alone = $service->queueSend($sites->first(), null);
    $group = $service->queueSendFor($isp, $sites, null);

    expect($group->is($alone))->toBeFalse()
        ->and($group->sites()->pluck('monitored_systems.id')->all())->not->toContain($sites->first()->id)
        ->and($group->subject)->toBe('Service outage – 2 sites on web-01');
});

it('emails a site again in its next outage', function () {
    Queue::fake();
    ConfigService::set('isp_email_sending', true);
    [$isp, $sites] = ispWithDownSites(2);
    $service = app(IspOutageEmailService::class);
    $first = $service->queueSendFor($isp, $sites, null);

    $sites->first()->update(['last_downtime_at' => now()->addMinute()->startOfSecond()]);

    $second = $service->queueSendFor($isp, $sites->fresh(['isp', 'server']), null);

    expect($second->is($first))->toBeFalse()
        ->and($second->sites()->pluck('monitored_systems.id')->all())->toBe([$sites->first()->id])
        ->and($second->monitored_system_id)->toBe($sites->first()->id);
});

it('records each site of a single-site email too', function () {
    Queue::fake();
    ConfigService::set('isp_email_sending', true);
    [, $sites] = ispWithDownSites(1);

    $notification = app(IspOutageEmailService::class)->queueSend($sites->first(), null);

    expect($notification->sites()->first()->pivot->outage_started_at)->toEqual($sites->first()->last_downtime_at->format('Y-m-d H:i:s'));
});

it('takes only the ISP own sites from a group link', function () {
    [$isp, $sites] = ispWithDownSites(2);
    $stranger = MonitoredSystem::factory()->create();

    $ids = $sites->pluck('id')->push($stranger->id)->implode(',');

    expect(app(IspOutageEmailService::class)->groupSites($isp, $ids)->pluck('id')->all())->toBe($sites->pluck('id')->all())
        ->and(app(IspOutageEmailService::class)->groupSites($isp, 'x,,'))->toBeEmpty();
});
