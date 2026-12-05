<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use App\Models\User;
use App\Services\SystemServices\ConfigService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-05 12:00:00'));
    $this->seed(RolePermissionSeeder::class);
    $this->admin = tap(User::factory()->create())->assignRole('admin');

    ConfigService::set('resolv_integration', true);
    ConfigService::set('resolv_base_url', 'https://resolv.example');
    ConfigService::set('resolv_api_key', 'rsv_SECRET');

    // The open and pending tickets Resolv lists; a test fills them in.
    $this->openTickets = [];
    Http::fake([
        'resolv.example/api/v1/tickets?*' => fn () => Http::response(['data' => $this->openTickets, 'meta' => ['total' => count($this->openTickets)]]),
        'resolv.example/api/v1/applications/summary' => Http::response(['data' => []]),
    ]);

    // Payments API went down at 11:30 and WatchTowerX opened TKT-00412 for it.
    $this->payments = MonitoredSystem::factory()->create([
        'name' => 'Payments API', 'is_active' => true, 'resolv_application_slug' => 'payments-api',
        'is_online' => false, 'last_downtime_at' => '2026-12-05 11:30:00',
    ]);
    $this->payments->resolvOutageTickets()->create([
        'application_slug' => 'payments-api', 'down_at' => '2026-12-05 11:30:00', 'status' => 'opened',
        'reference_id' => 'TKT-00412', 'ticket_url' => 'https://resolv.example/tickets/412',
    ]);

    $this->ticket = fn (string $reference, string $createdAt, string $slug = 'payments-api') => [
        'reference_id' => $reference, 'subject' => "Report {$reference}", 'status' => 'open', 'priority' => 'medium',
        'application' => ['slug' => $slug, 'name' => 'Payments API'], 'url' => "https://resolv.example/tickets/{$reference}",
        'created_at' => $createdAt,
    ];

    $this->board = fn () => $this->actingAs($this->admin)->get(route('ops-board.index'))->assertOk();
});

it('lists the tickets raised on a down system since it went down, oldest first', function () {
    $this->openTickets = [
        ($this->ticket)('TKT-00416', '2026-12-05T11:50:00+02:00'),
        ($this->ticket)('TKT-00415', '2026-12-05T11:40:00+02:00'),
    ];

    ($this->board)()->assertInertia(fn (Assert $page) => $page
        ->where('board.systems.0.outage_reports', [
            ['reference_id' => 'TKT-00415', 'subject' => 'Report TKT-00415', 'url' => 'https://resolv.example/tickets/TKT-00415', 'created_at' => '2026-12-05T11:40:00+02:00'],
            ['reference_id' => 'TKT-00416', 'subject' => 'Report TKT-00416', 'url' => 'https://resolv.example/tickets/TKT-00416', 'created_at' => '2026-12-05T11:50:00+02:00'],
        ]));
});

it('leaves out the outage ticket, older tickets and other applications', function () {
    $this->openTickets = [
        ($this->ticket)('TKT-00412', '2026-12-05T11:31:00+02:00'),
        ($this->ticket)('TKT-00398', '2026-12-05T09:00:00+02:00'),
        ($this->ticket)('TKT-00417', '2026-12-05T11:45:00+02:00', 'portal'),
        // 09:35 UTC is 11:35 here: after the outage began.
        ($this->ticket)('TKT-00418', '2026-12-05T09:35:00+00:00'),
    ];

    ($this->board)()->assertInertia(fn (Assert $page) => $page
        ->has('board.systems.0.outage_reports', 1)
        ->where('board.systems.0.outage_reports.0.reference_id', 'TKT-00418'));
});

it('lists no reports for a system that is up', function () {
    $this->payments->update(['is_online' => true]);
    $this->openTickets = [($this->ticket)('TKT-00415', '2026-12-05T11:40:00+02:00')];

    ($this->board)()->assertInertia(fn (Assert $page) => $page->where('board.systems.0.outage_reports', []));
});
