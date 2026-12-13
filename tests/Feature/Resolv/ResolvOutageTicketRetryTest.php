<?php

declare(strict_types=1);

use App\Jobs\OpenResolvOutageTicketJob;
use App\Jobs\PostResolvGroupedOutageJob;
use App\Models\MonitoredSystem;
use App\Models\ResolvOutageTicket;
use App\Models\User;
use App\Services\SystemServices\ConfigService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    ConfigService::set('resolv_integration', true);
    ConfigService::set('resolv_base_url', 'https://resolv.example');
    ConfigService::set('resolv_api_key', 'rsv_SECRET');

    $this->site = MonitoredSystem::factory()->create(['name' => 'Payments API', 'resolv_application_slug' => 'payments-api']);
    $this->failed = $this->site->resolvOutageTickets()->create([
        'application_slug' => 'payments-api', 'status' => ResolvOutageTicket::STATUS_FAILED,
        'down_at' => now()->subMinutes(10), 'last_error' => 'Resolv could not be reached.',
    ]);
    $this->admin = tap(User::factory()->create())->assignRole('admin');
});

it('opens a ticket that failed to open, once however often Retry is pressed', function () {
    Http::fake(['resolv.example/api/v1/tickets' => Http::response(['reference_id' => 'TKT-00500', 'url' => 'https://resolv.example/tickets/500'], 201)]);

    $this->actingAs($this->admin)->post(route('resolv-outage-tickets.retry', $this->failed))
        ->assertRedirect()->assertSessionHas('success');
    $this->actingAs($this->admin)->post(route('resolv-outage-tickets.retry', $this->failed))
        ->assertSessionHas('error');

    Http::assertSentCount(1);
    expect($this->failed->fresh())
        ->status->toBe(ResolvOutageTicket::STATUS_OPENED)
        ->reference_id->toBe('TKT-00500')
        ->last_error->toBeNull();
});

it('brings along the outages that gave up waiting for the ticket', function () {
    Queue::fake();
    $neighbour = MonitoredSystem::factory()->create(['resolv_application_slug' => 'shop']);
    $member = $neighbour->resolvOutageTickets()->create([
        'grouped_into_id' => $this->failed->id, 'application_slug' => 'shop', 'status' => ResolvOutageTicket::STATUS_FAILED,
        'down_at' => now()->subMinutes(9), 'last_error' => 'The shared ticket could not be opened: Resolv could not be reached.',
    ]);

    expect($member->retryAction())->toBeNull();

    $this->actingAs($this->admin)->post(route('resolv-outage-tickets.retry', $this->failed))->assertSessionHas('success');

    expect($this->failed->fresh()->status)->toBe(ResolvOutageTicket::STATUS_PENDING)
        ->and($member->fresh())->status->toBe(ResolvOutageTicket::STATUS_PENDING)->last_error->toBeNull();
    Queue::assertPushed(OpenResolvOutageTicketJob::class, 1);
});

it('notes a grouped outage again once the ticket it joined is open', function () {
    Queue::fake();
    $this->failed->update(['status' => ResolvOutageTicket::STATUS_OPENED, 'reference_id' => 'TKT-00500', 'last_error' => null]);
    $member = MonitoredSystem::factory()->create()->resolvOutageTickets()->create([
        'grouped_into_id' => $this->failed->id, 'application_slug' => 'shop', 'status' => ResolvOutageTicket::STATUS_FAILED,
        'down_at' => now()->subMinutes(9), 'last_error' => 'Resolv refused the note.',
    ]);

    expect($member->retryAction())->toBe(ResolvOutageTicket::RETRY_GROUP_NOTE);
    $this->actingAs($this->admin)->post(route('resolv-outage-tickets.retry', $member))->assertSessionHas('success');

    Queue::assertPushed(PostResolvGroupedOutageJob::class, fn ($job) => $job->ticket->is($member));
    expect($member->fresh()->status)->toBe(ResolvOutageTicket::STATUS_PENDING);
});

it('posts a recovery again when posting it failed', function () {
    Http::fake(['resolv.example/api/v1/tickets/*/events' => Http::response(['ok' => true], 201)]);
    $this->failed->update([
        'status' => ResolvOutageTicket::STATUS_OPENED, 'reference_id' => 'TKT-00500', 'last_error' => null,
        'recovered_at' => now()->subMinute(), 'recovery_error' => 'Resolv could not be reached.',
    ]);

    expect($this->failed->fresh()->retryAction())->toBe(ResolvOutageTicket::RETRY_RECOVERY);
    $this->actingAs($this->admin)->post(route('resolv-outage-tickets.retry', $this->failed))->assertSessionHas('success');

    expect($this->failed->fresh())->recovery_posted_at->not->toBeNull()->recovery_error->toBeNull()
        ->and($this->failed->fresh()->retryAction())->toBeNull();
});

it('retries nothing that has not failed, or while the integration is off', function () {
    Queue::fake();
    $opened = $this->site->resolvOutageTickets()->create([
        'application_slug' => 'payments-api', 'status' => ResolvOutageTicket::STATUS_OPENED, 'down_at' => now()->subDay(), 'recovered_at' => now()->subDay(),
    ]);

    $this->actingAs($this->admin)->post(route('resolv-outage-tickets.retry', $opened))->assertSessionHas('error');

    ConfigService::set('resolv_integration', false);
    $this->actingAs($this->admin)->post(route('resolv-outage-tickets.retry', $this->failed))->assertSessionHas('error');

    Queue::assertNothingPushed();
    expect($this->failed->fresh()->status)->toBe(ResolvOutageTicket::STATUS_FAILED);
});

it('is for those who may change the site', function () {
    Queue::fake();
    $viewer = tap(User::factory()->create())->assignRole('viewer');

    $this->post(route('resolv-outage-tickets.retry', $this->failed))->assertRedirect(route('login'));
    $this->actingAs($viewer)->post(route('resolv-outage-tickets.retry', $this->failed))->assertForbidden();

    Queue::assertNothingPushed();
});
