<?php

declare(strict_types=1);

use App\Jobs\OpenResolvOutageTicketJob;
use App\Jobs\PostResolvRecoveryEventJob;
use App\Jobs\SendSiteDownAlertJob;
use App\Models\MonitoredSystem;
use App\Models\ResolvOutageTicket;
use App\Services\MonitoredSystemServices\UrlMonitorService;
use App\Services\Resolv\ResolvClient;
use App\Services\Resolv\ResolvOutageService;
use App\Services\SystemServices\ConfigService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    ConfigService::set('resolv_integration', true);
    ConfigService::set('resolv_base_url', 'https://resolv.example');
    ConfigService::set('resolv_api_key', 'rsv_SECRET');

    $this->site = MonitoredSystem::factory()->create([
        'name' => 'Payments API',
        'is_active' => true,
        'is_online' => false,
        'http_online' => false,
        'status' => 'Down',
        'consecutive_failures' => 2,
        'last_downtime_at' => now()->subMinutes(2),
        'last_error' => 'Timeout after 10s',
        'resolv_application_slug' => 'payments-api',
    ]);

    $this->downAlert = fn (MonitoredSystem $site) => (fn () => $this->sendDownAlert($site))->call(app(UrlMonitorService::class));
    $this->backOnline = fn (MonitoredSystem $site) => (fn () => $this->handleSiteOnline($site, 120.0, 200))->call(app(UrlMonitorService::class));
});

it('queues one ticket on the first confirmed down alert, beside the usual alert', function () {
    Queue::fake();

    ($this->downAlert)($this->site);

    $ticket = ResolvOutageTicket::sole();
    expect($ticket->monitored_system_id)->toBe($this->site->id)
        ->and($ticket->application_slug)->toBe('payments-api')
        ->and($ticket->status)->toBe(ResolvOutageTicket::STATUS_PENDING)
        ->and($ticket->externalRef())->toBe("wtx-outage-{$ticket->id}");
    Queue::assertPushed(OpenResolvOutageTicketJob::class, 1);
    Queue::assertPushed(SendSiteDownAlertJob::class, 1);
});

it('never opens another ticket for a reminder', function () {
    Queue::fake();
    ($this->downAlert)($this->site);

    $this->site->forceFill(['consecutive_failures' => 20, 'last_alert_sent_at' => now()->subMinutes(31)])->save();
    ($this->downAlert)($this->site->fresh());

    expect(ResolvOutageTicket::count())->toBe(1);
    Queue::assertPushed(OpenResolvOutageTicketJob::class, 1);
    Queue::assertPushed(SendSiteDownAlertJob::class, 2);
});

it('opens nothing for unlinked systems, while switched off, or in a quiet maintenance window', function (Closure $site, bool $enabled) {
    Queue::fake();
    ConfigService::set('resolv_integration', $enabled);
    $this->site->forceFill($site())->save();

    ($this->downAlert)($this->site->fresh());

    expect(ResolvOutageTicket::count())->toBe(0);
    Queue::assertNotPushed(OpenResolvOutageTicketJob::class);
})->with([
    // Closures, so now() runs inside the test, after the app timezone is set.
    'no slug' => [fn () => ['resolv_application_slug' => null], true],
    'switched off' => [fn () => [], false],
    'maintenance' => [fn () => ['maintenance_starts_at' => now()->subHour(), 'maintenance_ends_at' => now()->addHour(), 'maintenance_suppress_alerts' => true], true],
]);

it('still sends the down alert when queueing the ticket fails', function () {
    Queue::fake();
    Log::spy();
    $this->mock(ResolvOutageService::class)->shouldReceive('outageConfirmed')->andThrow(new RuntimeException('database gone'));

    ($this->downAlert)($this->site);

    Queue::assertPushed(SendSiteDownAlertJob::class, 1);
    Log::shouldHaveReceived('error')->withArgs(fn ($message) => $message === 'Failed to queue a Resolv outage ticket')->once();
});

it('opens the ticket in Resolv with urgent priority and saves its reference', function () {
    Http::fake(['resolv.example/api/v1/tickets' => Http::response([
        'reference_id' => 'TKT-00412',
        'url' => 'https://resolv.example/tickets/412',
    ], 201)]);
    $ticket = $this->site->resolvOutageTickets()->create(['application_slug' => 'payments-api', 'down_at' => now()->subMinutes(2)]);

    OpenResolvOutageTicketJob::dispatchSync($ticket);

    expect($ticket->fresh())
        ->status->toBe(ResolvOutageTicket::STATUS_OPENED)
        ->reference_id->toBe('TKT-00412')
        ->ticket_url->toBe('https://resolv.example/tickets/412')
        ->opened_at->not->toBeNull();
    Http::assertSent(fn (Request $request) => $request['application'] === 'payments-api'
        && $request['subject'] === 'Payments API is down'
        && $request['priority'] === 'urgent'
        && $request['source'] === 'watchtowerx'
        && $request['external_ref'] === "wtx-outage-{$ticket->id}"
        && str_contains($request['description'], 'Timeout after 10s'));
});

it('retries when Resolv cannot be reached and records the failure at the end', function () {
    Http::fake(fn () => throw new ConnectionException('timed out'));
    $ticket = $this->site->resolvOutageTickets()->create(['application_slug' => 'payments-api', 'down_at' => now()]);
    $job = new OpenResolvOutageTicketJob($ticket);

    expect(fn () => $job->handle(app(ResolvClient::class)))
        ->toThrow(RuntimeException::class, 'Resolv could not be reached.');

    $job->failed(new RuntimeException('Resolv could not be reached.'));

    expect($ticket->fresh())
        ->status->toBe(ResolvOutageTicket::STATUS_FAILED)
        ->last_error->toBe('Resolv could not be reached.');
});

it('gives up at once when Resolv refuses the ticket', function () {
    Http::fake(['*' => Http::response(['message' => 'The selected application is invalid.'], 422)]);
    $ticket = $this->site->resolvOutageTickets()->create(['application_slug' => 'payments-api', 'down_at' => now()]);

    OpenResolvOutageTicketJob::dispatchSync($ticket);

    expect($ticket->fresh())
        ->status->toBe(ResolvOutageTicket::STATUS_FAILED)
        ->last_error->toBe('The selected application is invalid.');
});

it('posts a recovery event when the system is back up, without closing the ticket', function () {
    Queue::fake();
    $ticket = $this->site->resolvOutageTickets()->create([
        'application_slug' => 'payments-api',
        'status' => ResolvOutageTicket::STATUS_OPENED,
        'reference_id' => 'TKT-00412',
        'down_at' => now()->subMinutes(23),
    ]);
    $this->site->update(['last_alert_sent_at' => now()->subMinutes(21)]); // the down alert that opened the ticket

    ($this->backOnline)($this->site);

    expect($ticket->fresh()->recovered_at)->not->toBeNull();
    Queue::assertPushed(PostResolvRecoveryEventJob::class, 1);

    Http::fake(['resolv.example/api/v1/tickets/TKT-00412/events' => Http::response(['created_at' => now()->toIso8601String()], 201)]);
    (new PostResolvRecoveryEventJob($ticket->fresh()))->handle(app(ResolvClient::class));

    expect($ticket->fresh()->recovery_posted_at)->not->toBeNull();
    Http::assertSent(fn (Request $request) => $request['type'] === 'recovered'
        && $request['internal'] === true
        && $request['external_ref'] === "wtx-outage-{$ticket->id}"
        && str_contains($request['body'], 'Payments API recovered at')
        && str_contains($request['body'], 'after 23 minutes down'));
});

it('posts the recovery once the ticket opens when the system came back first', function () {
    $ticket = $this->site->resolvOutageTickets()->create(['application_slug' => 'payments-api', 'down_at' => now()->subMinutes(5)]);
    $this->site->update(['last_alert_sent_at' => now()->subMinutes(3)]); // the down alert that queued the ticket
    Queue::fake();
    ($this->backOnline)($this->site);
    Queue::assertNotPushed(PostResolvRecoveryEventJob::class);

    Http::fake(['resolv.example/api/v1/tickets' => Http::response(['reference_id' => 'TKT-00412'], 201)]);
    (new OpenResolvOutageTicketJob($ticket->fresh()))->handle(app(ResolvClient::class));

    Queue::assertPushed(PostResolvRecoveryEventJob::class, 1);
});

it('opens a new ticket for the next outage', function () {
    Queue::fake();
    ($this->downAlert)($this->site);
    ($this->backOnline)($this->site->fresh());

    $this->site->fresh()->forceFill(['is_online' => false, 'http_online' => false, 'consecutive_failures' => 2, 'last_alert_sent_at' => null])->save();
    ($this->downAlert)($this->site->fresh());

    expect(ResolvOutageTicket::count())->toBe(2)
        ->and(ResolvOutageTicket::ongoing()->count())->toBe(1);
});

it('counts outage tickets as history that blocks a force delete', function () {
    $this->site->resolvOutageTickets()->create(['application_slug' => 'payments-api', 'down_at' => now()]);

    expect($this->site->historyCounts())->toHaveKey('Resolv outage tickets', 1);
});
