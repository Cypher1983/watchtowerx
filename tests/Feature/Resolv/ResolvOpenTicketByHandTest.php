<?php

declare(strict_types=1);

use App\Jobs\OpenResolvOutageTicketJob;
use App\Jobs\PostResolvGroupedOutageJob;
use App\Jobs\PostResolvRecoveryEventJob;
use App\Models\MonitoredSystem;
use App\Models\ResolvOutageTicket;
use App\Models\Server;
use App\Models\User;
use App\Services\Resolv\ResolvOutageService;
use App\Services\SystemServices\ConfigService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    Queue::fake();
    $this->seed(RolePermissionSeeder::class);
    $this->admin = tap(User::factory()->create())->assignRole('admin');
    ConfigService::set('resolv_integration', true);
    ConfigService::set('resolv_base_url', 'https://resolv.example');
    ConfigService::set('resolv_api_key', 'rsv_SECRET');

    $this->server = Server::factory()->create();

    // A website whose HTTP outage was alerted $minutesAgo and has no ticket.
    $this->down = fn (array $attributes = [], int $minutesAgo = 10) => MonitoredSystem::factory()->create([
        'type' => 'Website',
        'http_checks_enabled' => true,
        'is_active' => true,
        'is_online' => false,
        'http_online' => false,
        'server_id' => $this->server->id,
        'last_downtime_at' => now()->subMinutes($minutesAgo),
        'last_alert_sent_at' => now()->subMinutes($minutesAgo),
        'resolv_application_slug' => 'shop',
        ...$attributes,
    ]);

    $this->open = fn (MonitoredSystem $site) => $this->actingAs($this->admin)
        ->from(route('monitored-sites.show', $site))
        ->post(route('monitored-sites.resolv-ticket.open', $site));
});

it('opens a ticket for an alerted outage that has none, once however often it is pressed', function () {
    $site = ($this->down)();

    ($this->open)($site)->assertRedirect(route('monitored-sites.show', $site))->assertSessionHas('success');
    ($this->open)($site)->assertSessionHas('error');

    $ticket = $site->resolvOutageTickets()->sole();
    expect($ticket->status)->toBe(ResolvOutageTicket::STATUS_PENDING)
        ->and($ticket->application_slug)->toBe('shop')
        ->and($ticket->down_at->equalTo($site->last_downtime_at))->toBeTrue()
        ->and($ticket->grouped_into_id)->toBeNull();
    Queue::assertPushed(OpenResolvOutageTicketJob::class, 1);
});

it('opens nothing when the outage cannot get a ticket', function (Closure $setup) {
    $site = ($this->down)();
    $setup($site);

    expect(app(ResolvOutageService::class)->canOpenFor($site->fresh()))->toBeFalse();
    ($this->open)($site->fresh())->assertSessionHas('error');

    expect($site->resolvOutageTickets()->where('status', ResolvOutageTicket::STATUS_PENDING)->exists())->toBeFalse();
    Queue::assertNotPushed(OpenResolvOutageTicketJob::class);
})->with([
    'integration off' => [fn () => ConfigService::set('resolv_integration', false)],
    'site not linked to Resolv' => [fn (MonitoredSystem $site) => $site->update(['resolv_application_slug' => null])],
    'monitoring paused' => [fn (MonitoredSystem $site) => $site->update(['is_active' => false])],
    'down only on its beacon' => [fn (MonitoredSystem $site) => $site->update(['http_online' => true])],
    'down alert not sent yet' => [fn (MonitoredSystem $site) => $site->update(['last_alert_sent_at' => null])],
    'ticket that failed' => [fn (MonitoredSystem $site) => ResolvOutageTicket::create([
        'monitored_system_id' => $site->id,
        'application_slug' => 'shop',
        'status' => ResolvOutageTicket::STATUS_FAILED,
        'down_at' => $site->last_downtime_at,
    ])],
]);

it('joins the ticket of a neighbour that went down at the same time', function () {
    $neighbour = ($this->down)(['resolv_application_slug' => 'mail']);
    $shared = ResolvOutageTicket::create([
        'monitored_system_id' => $neighbour->id,
        'application_slug' => 'mail',
        'status' => ResolvOutageTicket::STATUS_OPENED,
        'down_at' => $neighbour->last_downtime_at,
        'reference_id' => 'TKT-1',
        'ticket_url' => 'https://resolv.example/t/1',
    ]);
    $site = ($this->down)(minutesAgo: 9);

    ($this->open)($site)->assertSessionHas('success');

    expect($site->resolvOutageTickets()->sole()->grouped_into_id)->toBe($shared->id);
    Queue::assertPushed(PostResolvGroupedOutageJob::class, 1);
    Queue::assertNotPushed(OpenResolvOutageTicketJob::class);
});

it('posts the recovery of a ticket opened by hand', function () {
    $site = ($this->down)();
    ($this->open)($site);
    $site->resolvOutageTickets()->sole()->update(['status' => ResolvOutageTicket::STATUS_OPENED, 'reference_id' => 'TKT-2']);

    app(ResolvOutageService::class)->outageRecovered($site);

    Queue::assertPushed(PostResolvRecoveryEventJob::class, 1);
    expect($site->resolvOutageTickets()->sole()->recovered_at)->not->toBeNull();
});

it('offers Open ticket only to those who may update the site', function () {
    $site = ($this->down)();
    $viewer = tap(User::factory()->create())->assignRole('viewer');

    $this->actingAs($this->admin)->get(route('monitored-sites.show', $site))
        ->assertInertia(fn (Assert $page) => $page->where('site.can_open_ticket', true));
    $this->actingAs($viewer)->get(route('monitored-sites.show', $site))
        ->assertInertia(fn (Assert $page) => $page->where('site.can_open_ticket', false));
    $this->actingAs($viewer)->post(route('monitored-sites.resolv-ticket.open', $site))->assertForbidden();

    expect($site->resolvOutageTickets()->exists())->toBeFalse();
});
