<?php

declare(strict_types=1);

use App\Models\Error;
use App\Models\Isp;
use App\Models\MonitoredSystem;
use App\Models\ResolvOutageTicket;
use App\Models\Server;
use App\Services\MonitoredSystemServices\SiteAlertMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    // The tests run in Africa/Johannesburg (phpunit.xml).
    $this->travelTo('2026-12-13 14:32:00');
    $this->site = MonitoredSystem::factory()->create([
        'name' => 'Customer portal',
        'url' => 'https://portal.example.com',
        'server_id' => Server::factory()->create(['name' => 'web-01'])->id,
        'isp_id' => Isp::factory()->create(['name' => 'Fibre Co', 'support_email' => null, 'info_email' => null])->id,
        'is_active' => true, 'http_online' => false, 'is_online' => false, 'status' => 'Down',
        'last_downtime_at' => '2026-12-13 14:02:00',
    ]);
    $this->messages = app(SiteAlertMessage::class);
});

function timeoutError(MonitoredSystem $site): Error
{
    return Error::create([
        'system_id' => $site->id,
        'error_type' => 'TimeoutError',
        'error_code' => '28',
        'error_message' => 'Connection timed out',
        'occurred_at' => now(),
    ]);
}

it('says it all on the first line of a down alert, then the cause, place, time and links', function () {
    ResolvOutageTicket::create([
        'monitored_system_id' => $this->site->id, 'application_slug' => 'portal', 'status' => ResolvOutageTicket::STATUS_OPENED,
        'down_at' => '2026-12-13 14:02:00', 'reference_id' => 'TKT-00412', 'ticket_url' => 'https://resolv.example/tickets/412',
    ]);

    $lines = explode("\n", $this->messages->down($this->site, false, timeoutError($this->site)));

    expect($lines)->toBe([
        '🚨 *Customer portal is DOWN · 30 min*',
        'https://portal\.example\.com',
        '*Cause:* Connection timed out',
        '*Server:* web\-01 · *ISP:* Fibre Co',
        '*Down since:* 13 Dec 14:02 SAST',
        '_Nothing answered in time: the server may be down, overloaded or behind a firewall\._',
        '[Open in WatchTowerX]('.route('monitored-sites.show', $this->site).') · [Ticket TKT\-00412](https://resolv.example/tickets/412)',
    ]);
});

it('words a reminder as still down and leaves out what it does not know', function () {
    $this->site->update(['server_id' => null, 'isp_id' => null]);

    $message = $this->messages->down($this->site->fresh(), true, null);

    expect($message)->toStartWith('⏰ *Customer portal is still DOWN · 30 min*')
        ->not->toContain('Cause:')
        ->not->toContain('Server:')
        ->not->toContain('ISP:')
        ->not->toContain('Ticket');
});

it('gives a recovery the outage it ended, with exact times', function () {
    $this->site->update(['http_online' => true, 'is_online' => true, 'status' => 'Up']);

    expect(explode("\n", $this->messages->up($this->site, 412.4, 200)))->toBe([
        '✅ *Customer portal is back UP · down 30 min*',
        'https://portal\.example\.com',
        '*Response:* HTTP 200 in 412 ms',
        '*Down:* 13 Dec 14:02 SAST → 14:32 SAST',
        '[Open in WatchTowerX]('.route('monitored-sites.show', $this->site).')',
    ]);
});

it('says when the site answers again but its system is still down', function () {
    $this->site->update(['http_online' => true, 'beacon_online' => false, 'is_online' => false]);

    expect($this->messages->up($this->site, 300, 200))
        ->toStartWith('✅ *Customer portal answers again · down 30 min*')
        ->toContain('_This signal recovered, but the system is still down: Down \(beacon silent\)\._');
});

it('writes durations short', function (int $minutes, string $expected) {
    expect(SiteAlertMessage::duration($minutes))->toBe($expected);
})->with([
    [0, '1 min'],
    [3, '3 min'],
    [60, '1 h'],
    [125, '2 h 5 min'],
    [1440, '1 d'],
    [1620, '1 d 3 h'],
]);
