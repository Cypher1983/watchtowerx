<?php

declare(strict_types=1);

use App\Jobs\OpenResolvOutageTicketJob;
use App\Jobs\PostResolvGroupedOutageJob;
use App\Jobs\PostResolvRecoveryEventJob;
use App\Models\MonitoredSystem;
use App\Models\ResolvOutageTicket;
use App\Models\Server;
use App\Services\Resolv\ResolvClient;
use App\Services\Resolv\ResolvOutageService;
use App\Services\SystemServices\ConfigService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-05 12:00:00'));
    ConfigService::set('resolv_integration', true);
    ConfigService::set('resolv_base_url', 'https://resolv.example');
    ConfigService::set('resolv_api_key', 'rsv_SECRET');

    $this->server = Server::factory()->create(['name' => 'web-01']);

    // A website on web-01 (unless told otherwise) that went down $minutesAgo.
    $this->down = fn (string $name, float $minutesAgo, array $attributes = []) => MonitoredSystem::factory()->create([
        'name' => $name,
        'type' => 'Website',
        'http_checks_enabled' => true,
        'is_active' => true,
        'is_online' => false,
        'server_id' => $this->server->id,
        'last_downtime_at' => now()->subSeconds((int) ($minutesAgo * 60)),
        'resolv_application_slug' => str($name)->slug()->toString(),
        ...$attributes,
    ]);

    $this->confirm = fn (MonitoredSystem $system) => app(ResolvOutageService::class)->outageConfirmed($system);
});

it('lets a second outage on the same server join the first one\'s ticket', function () {
    Queue::fake();
    $first = ($this->confirm)(($this->down)('Payments API', 3));
    $second = ($this->confirm)(($this->down)('Mail relay', 2));

    expect($first->grouped_into_id)->toBeNull()
        ->and($second->grouped_into_id)->toBe($first->id)
        ->and($second->groupedInto->is($first))->toBeTrue()
        ->and($first->groupMembers->modelKeys())->toBe([$second->id]);
    // One ticket to open; the second waits for it.
    Queue::assertPushed(OpenResolvOutageTicketJob::class, 1);
    Queue::assertNotPushed(PostResolvGroupedOutageJob::class);
});

it('notes the second outage at once when the shared ticket is already open', function () {
    Queue::fake();
    $first = ($this->confirm)(($this->down)('Payments API', 3));
    $first->update(['status' => ResolvOutageTicket::STATUS_OPENED, 'reference_id' => 'TKT-00412', 'ticket_url' => 'https://resolv.example/tickets/412']);

    $second = ($this->confirm)(($this->down)('Mail relay', 2));

    Queue::assertPushed(PostResolvGroupedOutageJob::class, fn ($job) => $job->ticket->is($second));
});

it('opens a ticket of its own for an outage on another server, too far apart, or after the first recovered or failed', function (Closure $neighbour) {
    Queue::fake();
    $first = ($this->confirm)(($this->down)('Payments API', 10));

    $second = ($this->confirm)($neighbour($this, $first));

    expect($second->grouped_into_id)->toBeNull();
    Queue::assertPushed(OpenResolvOutageTicketJob::class, 2);
})->with([
    'another server' => [fn ($test) => ($test->down)('Mail relay', 9, ['server_id' => Server::factory()->create()->id])],
    'more than 2 minutes apart' => [fn ($test) => ($test->down)('Mail relay', 7)],
    'first already recovered' => [function ($test, ResolvOutageTicket $first) {
        $first->update(['recovered_at' => now()]);

        return ($test->down)('Mail relay', 9);
    }],
    'first failed to open' => [function ($test, ResolvOutageTicket $first) {
        $first->update(['status' => ResolvOutageTicket::STATUS_FAILED]);

        return ($test->down)('Mail relay', 9);
    }],
]);

it('groups by resolved address for sites without an assigned server', function () {
    Queue::fake();
    $first = ($this->confirm)(($this->down)('Payments API', 3, ['server_id' => null, 'resolved_ip' => '10.0.0.5']));
    $second = ($this->confirm)(($this->down)('Mail relay', 2, ['server_id' => null, 'resolved_ip' => '10.0.0.5']));

    expect($second->grouped_into_id)->toBe($first->id);
});

it('joins the earliest outage, never one that joined another', function () {
    Queue::fake();
    $first = ($this->confirm)(($this->down)('Payments API', 3));
    ($this->confirm)(($this->down)('Mail relay', 2.5));
    $third = ($this->confirm)(($this->down)('Booking site', 2));

    expect($third->grouped_into_id)->toBe($first->id);
});

it('notes the waiting outages once the shared ticket opens', function () {
    Queue::fake();
    $first = ($this->confirm)(($this->down)('Payments API', 3));
    $second = ($this->confirm)(($this->down)('Mail relay', 2));
    Http::fake(['resolv.example/api/v1/tickets' => Http::response(['reference_id' => 'TKT-00412', 'url' => 'https://resolv.example/tickets/412'], 201)]);

    (new OpenResolvOutageTicketJob($first->fresh()))->handle(app(ResolvClient::class));

    Queue::assertPushed(PostResolvGroupedOutageJob::class, fn ($job) => $job->ticket->is($second));
});

it('posts an internal note on the shared ticket and takes its reference', function () {
    Queue::fake();
    $first = ($this->confirm)(($this->down)('Payments API', 3));
    $first->update(['status' => ResolvOutageTicket::STATUS_OPENED, 'reference_id' => 'TKT-00412', 'ticket_url' => 'https://resolv.example/tickets/412']);
    $second = ($this->confirm)(($this->down)('Mail relay', 2));
    Http::fake(['resolv.example/api/v1/tickets/TKT-00412/events' => Http::response(['created_at' => now()->toIso8601String()], 201)]);

    (new PostResolvGroupedOutageJob($second->fresh()))->handle(app(ResolvClient::class));

    expect($second->fresh())
        ->status->toBe(ResolvOutageTicket::STATUS_OPENED)
        ->reference_id->toBe('TKT-00412')
        ->ticket_url->toBe('https://resolv.example/tickets/412');
    Http::assertSent(fn (Request $request) => $request['type'] === 'update'
        && $request['internal'] === true
        // Resolv answers 409 unless the reference is the one the ticket was opened with (#227).
        && $request['external_ref'] === "wtx-outage-{$first->id}"
        && str_starts_with($request['body'], 'Also down: Mail relay, on the same server as Payments API, since'));
    Queue::assertNotPushed(PostResolvRecoveryEventJob::class);
});

it('posts a grouped outage\'s recovery with the shared ticket\'s reference, and its own outage\'s with its own', function () {
    Queue::fake();
    $first = ($this->confirm)(($this->down)('Payments API', 3));
    $first->update(['status' => ResolvOutageTicket::STATUS_OPENED, 'reference_id' => 'TKT-00412']);
    $second = ($this->confirm)(($this->down)('Mail relay', 2));
    expect($second->grouped_into_id)->toBe($first->id);
    $second->update(['status' => ResolvOutageTicket::STATUS_OPENED, 'reference_id' => 'TKT-00412', 'recovered_at' => now()]);
    $first->update(['recovered_at' => now()]);
    Http::fake(['resolv.example/api/v1/tickets/TKT-00412/events' => Http::response(['created_at' => now()->toIso8601String()], 201)]);

    (new PostResolvRecoveryEventJob($second->fresh()))->handle(app(ResolvClient::class));
    (new PostResolvRecoveryEventJob($first->fresh()))->handle(app(ResolvClient::class));

    $refs = collect(Http::recorded())->map(fn (array $pair) => $pair[0]['external_ref'])->all();
    expect($refs)->toBe(["wtx-outage-{$first->id}", "wtx-outage-{$first->id}"])
        ->and($second->fresh()->recovery_posted_at)->not->toBeNull()
        ->and($first->fresh()->recovery_posted_at)->not->toBeNull();
});

it('notes the recovery too when the system came back before the note went in', function () {
    Queue::fake();
    $first = ($this->confirm)(($this->down)('Payments API', 3));
    $first->update(['status' => ResolvOutageTicket::STATUS_OPENED, 'reference_id' => 'TKT-00412']);
    $second = ($this->confirm)(($this->down)('Mail relay', 2));
    $second->update(['recovered_at' => now()]);
    Http::fake(['resolv.example/api/v1/tickets/TKT-00412/events' => Http::response([], 201)]);

    (new PostResolvGroupedOutageJob($second->fresh()))->handle(app(ResolvClient::class));

    Queue::assertPushed(PostResolvRecoveryEventJob::class, fn ($job) => $job->ticket->is($second));
});

it('marks the waiting outages failed when the shared ticket cannot be opened', function () {
    Queue::fake();
    $first = ($this->confirm)(($this->down)('Payments API', 3));
    $second = ($this->confirm)(($this->down)('Mail relay', 2));

    (new OpenResolvOutageTicketJob($first->fresh()))->failed(new RuntimeException('Unknown application.'));

    expect($second->fresh())
        ->status->toBe(ResolvOutageTicket::STATUS_FAILED)
        ->last_error->toBe('The shared ticket could not be opened: Unknown application.');
});
