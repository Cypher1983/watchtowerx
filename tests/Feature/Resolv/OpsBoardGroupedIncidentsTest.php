<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use App\Models\User;
use App\Services\SystemServices\ConfigService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->admin = tap(User::factory()->create())->assignRole('admin');

    ConfigService::set('resolv_integration', true);
    ConfigService::set('resolv_base_url', 'https://resolv.example');
    ConfigService::set('resolv_api_key', 'rsv_SECRET');
    Http::fake([
        'resolv.example/api/v1/tickets?*' => Http::response(['data' => [], 'meta' => ['total' => 0]]),
        'resolv.example/api/v1/applications/summary' => Http::response(['data' => []]),
    ]);

    $this->down = fn (string $name) => MonitoredSystem::factory()->create([
        'name' => $name, 'is_active' => true, 'is_online' => false, 'last_downtime_at' => now()->subMinutes(5),
        'resolv_application_slug' => str($name)->slug()->toString(),
    ]);

    // Mail relay's outage joined Payments API's ticket.
    $this->payments = ($this->down)('Payments API');
    $this->mail = ($this->down)('Mail relay');
    $first = $this->payments->resolvOutageTickets()->create([
        'application_slug' => 'payments-api', 'down_at' => now()->subMinutes(5), 'status' => 'opened', 'reference_id' => 'TKT-00412',
    ]);
    $this->mail->resolvOutageTickets()->create([
        'grouped_into_id' => $first->id, 'application_slug' => 'mail-relay', 'down_at' => now()->subMinutes(4), 'status' => 'opened', 'reference_id' => 'TKT-00412',
    ]);

    $this->board = fn () => $this->actingAs($this->admin)->get(route('ops-board.index'))->assertOk();
});

it('says which system a grouped outage went down with', function () {
    // Systems come sorted by name: Mail relay, then Payments API.
    ($this->board)()->assertInertia(fn (Assert $page) => $page
        ->where('board.systems.0.name', 'Mail relay')
        ->where('board.systems.0.grouped_with', ['id' => $this->payments->id, 'name' => 'Payments API'])
        ->where('board.systems.0.outage_ticket.reference_id', 'TKT-00412')
        ->where('board.systems.1.grouped_with', null));
});

it('sends no group for a system that is up again', function () {
    $this->mail->update(['is_online' => true]);

    ($this->board)()->assertInertia(fn (Assert $page) => $page->where('board.systems.0.grouped_with', null));
});
