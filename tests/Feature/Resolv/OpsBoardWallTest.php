<?php

declare(strict_types=1);

use App\Models\HealthLog;
use App\Models\MonitoredSystem;
use App\Models\ResolvOutageTicket;
use App\Models\User;
use App\Services\SystemServices\ConfigService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->admin = tap(User::factory()->create(['name' => 'Thandi M.']))->assignRole('admin');

    ConfigService::set('resolv_integration', true);
    ConfigService::set('resolv_base_url', 'https://resolv.example');
    ConfigService::set('resolv_api_key', 'rsv_SECRET');

    // Open tickets Resolv lists when asked without filters; any filter returns none.
    $this->openTickets = [];
    Http::fake([
        'resolv.example/api/v1/tickets?*' => fn (Request $request) => Http::response(isset($request['priority'])
            ? ['data' => [], 'meta' => ['total' => 0]]
            : ['data' => $this->openTickets, 'meta' => ['total' => count($this->openTickets)]]),
        'resolv.example/api/v1/applications/summary' => Http::response(['data' => []]),
    ]);

    $this->linked = fn (array $attributes = []) => MonitoredSystem::factory()->create([
        'is_active' => true,
        'resolv_application_slug' => 'payments-api',
        ...$attributes,
    ]);

    $this->wall = fn () => $this->actingAs($this->admin)->get(route('ops-board.index'))->assertOk();
});

it('says since when a down system is down, why, and who acknowledged it', function () {
    $downAt = now()->subMinutes(14)->startOfSecond();
    ($this->linked)([
        'is_online' => false,
        'status' => 'Down',
        'http_online' => false,
        'last_downtime_at' => $downAt,
        'outage_acknowledged_at' => now(),
        'outage_acknowledged_by' => $this->admin->id,
    ]);

    ($this->wall)()->assertInertia(fn (Assert $page) => $page
        ->where('board.systems.0.is_online', false)
        ->where('board.systems.0.down_since', $downAt->toIso8601String())
        ->where('board.systems.0.down_sources', ['http'])
        ->where('board.systems.0.acknowledged_by', 'Thandi M.'));
});

it('does not count an acknowledgement from an earlier outage', function () {
    ($this->linked)([
        'is_online' => false,
        'http_online' => false,
        'last_downtime_at' => now()->subMinutes(5),
        'outage_acknowledged_at' => now()->subDay(),
        'outage_acknowledged_by' => $this->admin->id,
    ]);

    ($this->wall)()->assertInertia(fn (Assert $page) => $page->where('board.systems.0.acknowledged_by', null));
});

it('sends no down time for a system that is up', function () {
    ($this->linked)(['is_online' => true, 'last_downtime_at' => now()->subDay()]);

    ($this->wall)()->assertInertia(fn (Assert $page) => $page
        ->where('board.systems.0.down_since', null)
        ->where('board.systems.0.down_sources', [])
        ->where('board.systems.0.acknowledged_by', null));
});

it('sends the newest response time, or null without HTTP probes', function () {
    ($this->linked)(['name' => 'A site', 'response_times' => [312.4, 980, 120]]);
    ($this->linked)(['name' => 'B agent only', 'response_times' => null]);

    ($this->wall)()->assertInertia(fn (Assert $page) => $page
        ->where('board.systems.0.response_ms', 312)
        ->where('board.systems.1.response_ms', null));
});

it('sends the latest BeaconX report and flags a silent one', function () {
    $fresh = ($this->linked)(['name' => 'A fresh', 'enable_beaconx_monitoring' => true]);
    HealthLog::factory()->for($fresh, 'monitoredSystem')->create(['cpu_usage' => 40, 'created_at' => now()->subHour()]);
    HealthLog::factory()->for($fresh, 'monitoredSystem')->create(['cpu_usage' => 91.5, 'ram_usage' => 62, 'disk_usage' => 71, 'created_at' => now()->subMinute()]);

    $silent = ($this->linked)(['name' => 'B silent', 'enable_beaconx_monitoring' => true]);
    HealthLog::factory()->for($silent, 'monitoredSystem')->create(['created_at' => now()->subHour()]);

    $off = ($this->linked)(['name' => 'C beacon off', 'enable_beaconx_monitoring' => false]);
    HealthLog::factory()->for($off, 'monitoredSystem')->create(['created_at' => now()->subMinute()]);

    ($this->linked)(['name' => 'D never reported', 'enable_beaconx_monitoring' => true]);

    ($this->wall)()->assertInertia(fn (Assert $page) => $page
        ->where('board.systems.0.metrics.cpu', 91.5)
        ->where('board.systems.0.metrics.ram', 62)
        ->where('board.systems.0.metrics.disk', 71)
        ->where('board.systems.0.metrics.stale', false)
        ->where('board.systems.1.metrics.stale', true)
        ->where('board.systems.2.metrics', null)
        ->where('board.systems.3.metrics', null));
});

it("sends the current outage's Resolv ticket for a down system only", function () {
    $down = ($this->linked)(['name' => 'A down', 'is_online' => false, 'http_online' => false, 'last_downtime_at' => now()->subMinutes(3)]);
    $down->resolvOutageTickets()->create([
        'application_slug' => 'payments-api', 'down_at' => now()->subDay(), 'recovered_at' => now()->subDay()->addHour(),
        'status' => ResolvOutageTicket::STATUS_OPENED, 'reference_id' => 'TKT-00100',
    ]);
    $down->resolvOutageTickets()->create([
        'application_slug' => 'payments-api', 'down_at' => now()->subMinutes(3),
        'status' => ResolvOutageTicket::STATUS_OPENED, 'reference_id' => 'TKT-00412', 'ticket_url' => 'https://resolv.example/tickets/412',
    ]);

    $opening = ($this->linked)(['name' => 'B opening', 'is_online' => false, 'http_online' => false, 'last_downtime_at' => now()]);
    $opening->resolvOutageTickets()->create(['application_slug' => 'payments-api', 'down_at' => now()]);

    $up = ($this->linked)(['name' => 'C up']);
    $up->resolvOutageTickets()->create([
        'application_slug' => 'payments-api', 'down_at' => now()->subMinutes(10),
        'status' => ResolvOutageTicket::STATUS_OPENED, 'reference_id' => 'TKT-00300',
    ]);

    ($this->wall)()->assertInertia(fn (Assert $page) => $page
        ->where('board.systems.0.outage_ticket.status', ResolvOutageTicket::STATUS_OPENED)
        ->where('board.systems.0.outage_ticket.reference_id', 'TKT-00412')
        ->where('board.systems.0.outage_ticket.url', 'https://resolv.example/tickets/412')
        ->where('board.systems.1.outage_ticket.status', ResolvOutageTicket::STATUS_PENDING)
        ->where('board.systems.1.outage_ticket.reference_id', null)
        ->where('board.systems.2.outage_ticket', null));
});

it('says which systems can be checked over HTTP now', function () {
    ($this->linked)(['name' => 'A website', 'type' => 'Website', 'http_checks_enabled' => true]);
    ($this->linked)(['name' => 'B checks off', 'type' => 'Website', 'http_checks_enabled' => false]);
    ($this->linked)(['name' => 'C mailbox', 'type' => 'Email', 'http_checks_enabled' => true]);

    ($this->wall)()->assertInertia(fn (Assert $page) => $page
        ->where('board.systems.0.http_checkable', true)
        ->where('board.systems.1.http_checkable', false)
        ->where('board.systems.2.http_checkable', false));
});

it("adds the outage ticket's priority, assignee and SLA from all open tickets, whatever the filters", function () {
    // The filtered list (priority=low) leaves the outage ticket out; the open list has it.
    $this->openTickets = [[
        'reference_id' => 'TKT-00412', 'priority' => 'urgent', 'assignee' => ['name' => 'Thandi M.'],
        'sla_due_at' => '2026-12-05T16:00:00+02:00', 'sla_breached_at' => null,
    ]];

    $down = ($this->linked)(['is_online' => false, 'http_online' => false, 'last_downtime_at' => now()]);
    $down->resolvOutageTickets()->create([
        'application_slug' => 'payments-api', 'down_at' => now(),
        'status' => ResolvOutageTicket::STATUS_OPENED, 'reference_id' => 'TKT-00412',
    ]);

    $this->actingAs($this->admin)->get(route('ops-board.index', ['priority' => 'low']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('board.tickets', [])
            ->where('board.systems.0.outage_ticket.priority', 'urgent')
            ->where('board.systems.0.outage_ticket.assignee', 'Thandi M.')
            ->where('board.systems.0.outage_ticket.sla_due_at', '2026-12-05T16:00:00+02:00')
            ->where('board.systems.0.outage_ticket.sla_breached_at', null));
});

it('leaves the details empty when the outage ticket is no longer open', function () {
    $down = ($this->linked)(['is_online' => false, 'http_online' => false, 'last_downtime_at' => now()]);
    $down->resolvOutageTickets()->create([
        'application_slug' => 'payments-api', 'down_at' => now(),
        'status' => ResolvOutageTicket::STATUS_OPENED, 'reference_id' => 'TKT-00412',
    ]);

    ($this->wall)()->assertInertia(fn (Assert $page) => $page
        ->where('board.systems.0.outage_ticket.reference_id', 'TKT-00412')
        ->where('board.systems.0.outage_ticket.assignee', null)
        ->where('board.systems.0.outage_ticket.priority', null));
});
