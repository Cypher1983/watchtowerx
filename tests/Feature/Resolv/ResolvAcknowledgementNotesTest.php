<?php

declare(strict_types=1);

use App\Jobs\PostResolvAcknowledgementEventJob;
use App\Models\MonitoredSystem;
use App\Models\ResolvOutageTicket;
use App\Models\Server;
use App\Models\User;
use App\Services\MonitoredSystemServices\OutageAcknowledgementService;
use App\Services\Resolv\ResolvClient;
use App\Services\SystemServices\ConfigService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-05 12:00:00'));
    $this->seed(RolePermissionSeeder::class);
    ConfigService::set('resolv_integration', true);
    ConfigService::set('resolv_base_url', 'https://resolv.example');
    ConfigService::set('resolv_api_key', 'rsv_SECRET');

    $this->jane = tap(User::factory()->create(['name' => 'Jane Admin']))->assignRole('admin');
    $this->site = MonitoredSystem::factory()->create([
        'name' => 'Payments API',
        'is_active' => true,
        'is_online' => false,
        'status' => 'Down',
        'last_downtime_at' => now()->subMinutes(5),
        'resolv_application_slug' => 'payments-api',
    ]);
    $this->ticket = fn (MonitoredSystem $site, array $attributes = []) => $site->resolvOutageTickets()->create([
        'application_slug' => 'payments-api',
        'status' => ResolvOutageTicket::STATUS_OPENED,
        'reference_id' => 'TKT-00412',
        'down_at' => now()->subMinutes(5),
        ...$attributes,
    ]);
    $this->acknowledge = fn (User $user) => app(OutageAcknowledgementService::class)->acknowledge($this->site->fresh(), $user);
});

it('queues a note on the outage ticket when someone acknowledges on the site page', function () {
    Queue::fake();
    $ticket = ($this->ticket)($this->site);

    $this->actingAs($this->jane)->post(route('monitored-sites.acknowledge', $this->site))->assertSessionHas('success');

    Queue::assertPushed(PostResolvAcknowledgementEventJob::class, fn ($job) => $job->ticket->is($ticket)
        && $job->acknowledgedBy === 'Jane Admin'
        && $job->acknowledgedAt->equalTo(now()));
});

it('notes it once per person: again by the same person adds nothing, someone else taking over does', function () {
    Queue::fake();
    ($this->ticket)($this->site);
    $sam = tap(User::factory()->create(['name' => 'Sam Agent']))->assignRole('admin');

    ($this->acknowledge)($this->jane);
    ($this->acknowledge)($this->jane);
    Queue::assertPushed(PostResolvAcknowledgementEventJob::class, 1);

    ($this->acknowledge)($sam);
    Queue::assertPushed(PostResolvAcknowledgementEventJob::class, 2);
    Queue::assertPushed(PostResolvAcknowledgementEventJob::class, fn ($job) => $job->acknowledgedBy === 'Sam Agent');
});

it('notes nothing without an open ticket for this outage, or with the integration off', function (Closure $arrange) {
    Queue::fake();
    $arrange->call($this);

    ($this->acknowledge)($this->jane);

    expect($this->site->fresh()->isOutageAcknowledged())->toBeTrue();
    Queue::assertNotPushed(PostResolvAcknowledgementEventJob::class);
})->with([
    'no ticket' => [fn () => null],
    'still opening' => [fn () => ($this->ticket)($this->site, ['status' => ResolvOutageTicket::STATUS_PENDING, 'reference_id' => null])],
    'failed to open' => [fn () => ($this->ticket)($this->site, ['status' => ResolvOutageTicket::STATUS_FAILED, 'reference_id' => null])],
    'a past outage' => [fn () => ($this->ticket)($this->site, ['recovered_at' => now()->subMinutes(10)])],
    'integration off' => [function () {
        ($this->ticket)($this->site);
        ConfigService::set('resolv_integration', false);
    }],
]);

it('posts an internal note with the outage ticket\'s reference', function () {
    $ticket = ($this->ticket)($this->site);
    Http::fake(['resolv.example/api/v1/tickets/TKT-00412/events' => Http::response(['data' => []], 201)]);

    (new PostResolvAcknowledgementEventJob($ticket, 'Jane Admin', now()))->handle(app(ResolvClient::class));

    Http::assertSent(fn (Request $request) => $request->url() === 'https://resolv.example/api/v1/tickets/TKT-00412/events'
        && $request['type'] === 'update'
        && $request['internal'] === true
        && $request['external_ref'] === "wtx-outage-{$ticket->id}"
        && $request['occurred_at'] === now()->toIso8601String()
        && str_starts_with($request['body'], 'Payments API acknowledged in WatchTowerX by Jane Admin at '));
});

it('posts a grouped outage\'s note with the shared ticket\'s reference', function () {
    $server = Server::factory()->create();
    $this->site->update(['server_id' => $server->id]);
    $shared = ($this->ticket)(MonitoredSystem::factory()->create(['server_id' => $server->id, 'resolv_application_slug' => 'mail']));
    $grouped = ($this->ticket)($this->site, ['grouped_into_id' => $shared->id]);
    Http::fake(['resolv.example/api/v1/tickets/TKT-00412/events' => Http::response(['data' => []], 201)]);

    (new PostResolvAcknowledgementEventJob($grouped, 'Jane Admin', now()))->handle(app(ResolvClient::class));

    Http::assertSent(fn (Request $request) => $request['external_ref'] === "wtx-outage-{$shared->id}");
});

it('gives up and logs when Resolv refuses the note', function () {
    Log::spy();
    $ticket = ($this->ticket)($this->site);
    Http::fake(['*' => Http::response(['message' => 'This ticket was not opened for that external reference.'], 409)]);

    PostResolvAcknowledgementEventJob::dispatchSync($ticket, 'Jane Admin', now());

    Log::shouldHaveReceived('error')->withArgs(fn ($message, $context) => $message === 'Failed to post a Resolv acknowledgement note'
        && $context['error'] === 'This ticket was not opened for that external reference.')->once();
});
