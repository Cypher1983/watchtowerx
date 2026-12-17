<?php

declare(strict_types=1);

use App\Jobs\SendIspOutageEmailJob;
use App\Models\Isp;
use App\Models\IspNotification;
use App\Models\MonitoredSystem;
use App\Models\Server;
use App\Services\MonitoredSystemServices\IspOutageEmailService;
use App\Services\SystemServices\ConfigService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;

uses(RefreshDatabase::class);

/**
 * @return array{0: Isp, 1: list<MonitoredSystem>}
 */
function groupLinkSites(): array
{
    $isp = Isp::factory()->create(['name' => 'Fibre Co', 'support_email' => 'support@fibre.co']);
    $server = Server::factory()->create(['name' => 'web-01']);
    $sites = MonitoredSystem::factory()->count(2)->sequence(['name' => 'Portal'], ['name' => 'Shop'])->create([
        'isp_id' => $isp->id, 'server_id' => $server->id, 'is_active' => true, 'http_online' => false,
        'last_downtime_at' => now()->subMinutes(10)->startOfSecond(),
    ]);

    return [$isp, $sites->all()];
}

function groupLink(Isp $isp, array $sites): string
{
    return URL::temporarySignedRoute(IspOutageEmailService::GROUP_ROUTE, now()->addDay(), [
        'isp' => $isp->id, 'sites' => collect($sites)->pluck('id')->implode(','),
    ]);
}

it('gives one link per ISP: the site link for one site, a group link for several', function () {
    [$isp, $sites] = groupLinkSites();
    $other = Isp::factory()->create(['name' => 'Other Net', 'support_email' => 'help@other.net']);
    $alone = MonitoredSystem::factory()->create(['isp_id' => $other->id, 'is_active' => true, 'http_online' => false]);
    $noAddress = MonitoredSystem::factory()->create([
        'isp_id' => Isp::factory()->create(['support_email' => null, 'info_email' => null])->id,
    ]);

    $links = app(IspOutageEmailService::class)->linksFor((new Collection([...$sites, $alone, $noAddress]))->load('isp'));

    expect($links)->toHaveCount(2)
        ->and($links[0]['isp']->is($isp))->toBeTrue()
        ->and($links[0]['url'])->toContain('/isp-outage-email/isp/'.$isp->id)
        ->and($links[1]['url'])->toContain('/isp-outage-email/'.$alone->id);
});

it('opens one draft for the whole group and records it once', function () {
    [$isp, $sites] = groupLinkSites();

    $this->get(groupLink($isp, $sites))->assertOk()->assertSee('2 sites on web-01')->assertSee('mailto:support%40fibre.co', false);
    $this->get(groupLink($isp, $sites))->assertOk();

    $draft = IspNotification::sole();
    expect($draft->channel)->toBe(IspNotification::CHANNEL_MAIL_APP)
        ->and($draft->sites()->count())->toBe(2);
});

it('refuses a group link that is unsigned, tampered or names none of the ISP sites', function () {
    [$isp, $sites] = groupLinkSites();

    $this->get(route(IspOutageEmailService::GROUP_ROUTE, ['isp' => $isp->id, 'sites' => $sites[0]->id]))->assertForbidden();
    $this->get(groupLink($isp, $sites).'0')->assertForbidden();
    $this->get(groupLink(Isp::factory()->create(['support_email' => 'a@b.co']), $sites))->assertNotFound();
});

it('previews the group email and sends it once when sending is on', function () {
    Queue::fake();
    ConfigService::set('isp_email_sending', true);
    [$isp, $sites] = groupLinkSites();

    $this->get(groupLink($isp, $sites))->assertOk()->assertSee('Send email')->assertSee('Site: Shop');

    $send = URL::temporarySignedRoute(IspOutageEmailService::GROUP_SEND_ROUTE, now()->addHour(), [
        'isp' => $isp->id, 'sites' => collect($sites)->pluck('id')->implode(','),
    ]);
    $this->post($send)->assertOk()->assertSee('Sending to Fibre Co');
    $this->post($send)->assertOk()->assertSee('Already emailed');

    Queue::assertPushed(SendIspOutageEmailJob::class, 1);
    $this->get(groupLink($isp, $sites))->assertOk()->assertDontSee('Send email');
});
