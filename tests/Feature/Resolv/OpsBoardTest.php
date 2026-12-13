<?php

declare(strict_types=1);

use App\Enums\Permission;
use App\Models\MonitoredSystem;
use App\Models\Role;
use App\Models\User;
use App\Services\SystemServices\ConfigService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->admin = tap(User::factory()->create())->assignRole('admin');

    ConfigService::set('resolv_integration', true);
    ConfigService::set('resolv_base_url', 'https://resolv.example');
    ConfigService::set('resolv_api_key', 'rsv_SECRET');

    $this->ticket = [
        'reference_id' => 'TKT-00412',
        'subject' => 'Payments API not responding',
        'status' => 'open',
        'priority' => 'urgent',
        'application' => ['slug' => 'payments-api', 'name' => 'Payments API'],
        'url' => 'https://resolv.example/tickets/412',
    ];
    $this->fakeResolv = fn () => Http::fake([
        'resolv.example/api/v1/tickets?*' => Http::response(['data' => [$this->ticket], 'meta' => ['total' => 1]]),
        'resolv.example/api/v1/applications/summary' => Http::response(['data' => [
            ['slug' => 'payments-api', 'open' => 3, 'pending' => 1, 'urgent' => 1, 'sla_at_risk' => 0, 'sla_breached' => 1, 'oldest_open_at' => '2026-12-01T14:02:00+02:00'],
        ]]),
    ]);
});

it('shows Resolv tickets and each linked system with its counts', function () {
    ($this->fakeResolv)();
    MonitoredSystem::factory()->create(['name' => 'Payments API', 'is_active' => true, 'resolv_application_slug' => 'payments-api']);
    MonitoredSystem::factory()->create(['name' => 'Portal', 'is_active' => true, 'resolv_application_slug' => 'portal']);
    MonitoredSystem::factory()->create(['name' => 'Unlinked', 'is_active' => true]);

    $this->actingAs($this->admin)->get(route('ops-board.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('OpsBoard/Index')
            ->where('board.enabled', true)
            ->where('board.tickets.0.reference_id', 'TKT-00412')
            ->where('board.total', 1)
            ->where('board.unreachable_since', null)
            ->has('board.systems', 2)
            ->where('board.systems.0.name', 'Payments API')
            ->where('board.systems.0.counts.open', 3)
            ->where('board.systems.0.counts.sla_breached', 1)
            ->where('board.systems.1.name', 'Portal')
            ->where('board.systems.1.counts', null)
            ->missing('board.summary'));
});

it('passes the filters to Resolv, open and pending by default', function () {
    ($this->fakeResolv)();

    $this->actingAs($this->admin)->get(route('ops-board.index'))->assertOk();
    $this->actingAs($this->admin)->get(route('ops-board.index', ['status' => 'resolved', 'priority' => 'urgent', 'application' => 'payments-api', 'sla' => 'breached']))->assertOk();

    Http::assertSent(fn (Request $request) => str_contains($request->url(), '/tickets?')
        && $request['status'] === 'open,pending' && ! isset($request['priority']));
    Http::assertSent(fn (Request $request) => str_contains($request->url(), '/tickets?')
        && $request['status'] === 'resolved' && $request['priority'] === 'urgent'
        && $request['application'] === 'payments-api' && $request['sla'] === 'breached');
});

it('rejects filters Resolv does not know', function () {
    Http::fake();

    $this->actingAs($this->admin)->get(route('ops-board.index', ['priority' => 'critical']))
        ->assertSessionHasErrors('priority');
    Http::assertNothingSent();
});

it('reads Resolv at most once every 30 seconds', function () {
    ($this->fakeResolv)();

    $this->actingAs($this->admin)->get(route('ops-board.index'));
    $this->travel(10)->seconds();
    $this->actingAs($this->admin)->get(route('ops-board.index'));
    Http::assertSentCount(2);

    $this->travel(31)->seconds();
    $this->actingAs($this->admin)->get(route('ops-board.index'));
    Http::assertSentCount(4);
});

it('keeps the last result and says since when Resolv is unreachable', function () {
    ($this->fakeResolv)();
    $this->actingAs($this->admin)->get(route('ops-board.index'));

    $this->travel(31)->seconds();
    Http::fake(fn () => throw new ConnectionException('timed out'));
    $downAt = now()->toIso8601String();

    $this->actingAs($this->admin)->get(route('ops-board.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('board.tickets.0.reference_id', 'TKT-00412')
            ->where('board.unreachable_since', $downAt)
            ->where('board.error', 'Resolv could not be reached.'));
});

it('says the integration is off and calls nothing', function () {
    Http::fake();
    ConfigService::set('resolv_integration', false);

    $this->actingAs($this->admin)->get(route('ops-board.index'))
        ->assertInertia(fn (Assert $page) => $page->where('board.enabled', false)->where('board.tickets', []));
    Http::assertNothingSent();
});

it('returns one ticket with its thread for the detail panel', function () {
    Http::fake(['resolv.example/api/v1/tickets/TKT-00412' => Http::response(['data' => [
        'reference_id' => 'TKT-00412',
        'description' => 'Outage confirmed.',
        'thread' => [['author' => 'Thandi M.', 'author_type' => 'agent', 'is_internal' => true, 'body' => 'Looking into it.']],
    ]])]);

    $this->actingAs($this->admin)->getJson(route('ops-board.ticket', 'TKT-00412'))
        ->assertOk()
        ->assertJsonPath('data.thread.0.body', 'Looking into it.');
});

it('reports a missing ticket as 404 and an unreachable Resolv as 502', function () {
    Http::fake([
        'resolv.example/api/v1/tickets/TKT-404' => Http::response(['message' => 'Ticket not found.'], 404),
        'resolv.example/api/v1/tickets/TKT-500' => fn () => throw new ConnectionException('timed out'),
    ]);

    $this->actingAs($this->admin)->getJson(route('ops-board.ticket', 'TKT-404'))
        ->assertNotFound()->assertJson(['message' => 'Ticket not found.']);
    $this->actingAs($this->admin)->getJson(route('ops-board.ticket', 'TKT-500'))
        ->assertStatus(502)->assertJson(['message' => 'Resolv could not be reached.']);
});

it('is admin-only until an admin grants the permission to a role', function () {
    ($this->fakeResolv)();
    $manager = tap(User::factory()->create())->assignRole('manager');

    $this->actingAs($manager)->get(route('ops-board.index'))->assertForbidden();
    $this->actingAs($manager)->getJson(route('ops-board.ticket', 'TKT-00412'))->assertForbidden();
    $this->actingAs($manager)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('auth.user.can.viewOpsBoard', false));

    Role::findByName('manager')->givePermissionTo(Permission::ViewOpsBoard->value);

    $this->actingAs($manager->fresh())->get(route('ops-board.index'))->assertOk();
    $this->actingAs($this->admin)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('auth.user.can.viewOpsBoard', true));
});

it('pages the ticket list past the first 100, counting pages from the total', function () {
    Http::fake([
        'resolv.example/api/v1/tickets?*' => Http::response(['data' => [$this->ticket], 'meta' => ['total' => 437]]),
        'resolv.example/api/v1/applications/summary' => Http::response(['data' => []]),
    ]);

    $this->actingAs($this->admin)->get(route('ops-board.index', ['status' => 'open', 'page' => 3]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('board.page', 3)
            ->where('board.last_page', 5)
            ->where('board.per_page', 100)
            ->where('board.total', 437));

    Http::assertSent(fn (Request $request) => str_contains($request->url(), '/tickets?')
        && $request['status'] === 'open' && (int) $request['page'] === 3 && (int) $request['per_page'] === 100);
    // Outage tickets still match the first page of open and pending tickets.
    Http::assertSent(fn (Request $request) => str_contains($request->url(), '/tickets?')
        && $request['status'] === 'open,pending' && (int) $request['page'] === 1);
});

it('starts at the first page and refuses a page out of range', function () {
    ($this->fakeResolv)();

    $this->actingAs($this->admin)->get(route('ops-board.index'))
        ->assertInertia(fn (Assert $page) => $page->where('board.page', 1)->where('board.last_page', 1));

    foreach ([0, 1001, 'two'] as $bad) {
        $this->actingAs($this->admin)->get(route('ops-board.index', ['page' => $bad]))->assertSessionHasErrors('page');
    }
});

it('shows the oldest open ticket\'s time on its system', function () {
    ($this->fakeResolv)();
    MonitoredSystem::factory()->create(['name' => 'Payments API', 'is_active' => true, 'resolv_application_slug' => 'payments-api']);

    $this->actingAs($this->admin)->get(route('ops-board.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('board.systems.0.counts.oldest_open_at', '2026-12-01T14:02:00+02:00'));
});
