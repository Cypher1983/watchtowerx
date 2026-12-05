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

    // The summary row Resolv sends for payments-api; a test sets its customers.
    $this->customers = [];
    Http::fake([
        'resolv.example/api/v1/tickets?*' => Http::response(['data' => [], 'meta' => ['total' => 0]]),
        'resolv.example/api/v1/applications/summary' => fn () => Http::response(['data' => [[
            'slug' => 'payments-api', 'name' => 'Payments API', 'open' => 0, 'pending' => 0, 'urgent' => 0,
            'sla_at_risk' => 0, 'sla_breached' => 0, 'oldest_open_at' => null, 'customers' => $this->customers,
        ]]]),
    ]);

    MonitoredSystem::factory()->create(['name' => 'Payments API', 'is_active' => true, 'resolv_application_slug' => 'payments-api']);

    $this->board = fn () => $this->actingAs($this->admin)->get(route('ops-board.index'))->assertOk();
});

it("sends each system's customers with their contacts' names and roles", function () {
    $this->customers = [
        ['name' => 'Example Bank', 'contacts' => [['name' => 'Jane Doe', 'role' => 'IT manager'], ['name' => 'Sam Lee', 'role' => null]]],
        ['name' => 'Example Travel', 'contacts' => []],
    ];

    ($this->board)()->assertInertia(fn (Assert $page) => $page
        ->where('board.systems.0.customers', [
            ['name' => 'Example Bank', 'contacts' => [['name' => 'Jane Doe', 'role' => 'IT manager'], ['name' => 'Sam Lee', 'role' => null]]],
            ['name' => 'Example Travel', 'contacts' => []],
        ]));
});

it('passes on only names and roles, whatever else Resolv sends', function () {
    $this->customers = [
        ['name' => 'Example Bank', 'email' => 'accounts@bank.example', 'contacts' => [['name' => 'Jane Doe', 'role' => 'IT manager', 'email' => 'jane@bank.example', 'phone' => '011 555 0100']]],
        ['contacts' => []],
        'not a customer',
    ];

    ($this->board)()->assertInertia(fn (Assert $page) => $page
        ->where('board.systems.0.customers', [
            ['name' => 'Example Bank', 'contacts' => [['name' => 'Jane Doe', 'role' => 'IT manager']]],
        ]));
});

it('sends no customers when Resolv lists none, or an older Resolv leaves them out', function () {
    ($this->board)()->assertInertia(fn (Assert $page) => $page->where('board.systems.0.customers', []));

    Http::fake([
        'resolv.example/api/v1/tickets?*' => Http::response(['data' => [], 'meta' => ['total' => 0]]),
        'resolv.example/api/v1/applications/summary' => Http::response(['data' => [['slug' => 'payments-api', 'open' => 0, 'pending' => 0]]]),
    ]);
    cache()->flush();

    ($this->board)()->assertInertia(fn (Assert $page) => $page->where('board.systems.0.customers', []));
});
