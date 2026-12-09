<?php

declare(strict_types=1);

use App\Models\Alert;
use App\Models\MonitoredSystem;
use App\Models\Server;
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

    $this->server = Server::factory()->create(['name' => 'web-01']);
    $this->hosted = MonitoredSystem::factory()->create([
        'name' => 'Shop', 'is_active' => true, 'status' => 'Up', 'is_online' => true,
        'server_id' => $this->server->id, 'resolv_application_slug' => 'shop',
    ]);
});

it('names each system\'s server on the Overview', function () {
    $this->actingAs($this->admin)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('systems.0.server.id', $this->server->id)
            ->where('systems.0.server.name', 'web-01'));
});

it('names each alert\'s server on the Alerts page', function () {
    Alert::create(['system_id' => $this->hosted->id, 'alert_type' => 'Info', 'message' => 'event']);

    $this->actingAs($this->admin)->get(route('recent-alerts'))
        ->assertInertia(fn (Assert $page) => $page->where('alerts.0.system.server.name', 'web-01'));
});

it('names each tile\'s server on the Ops Board', function () {
    ConfigService::set('resolv_integration', true);
    ConfigService::set('resolv_base_url', 'https://resolv.example');
    ConfigService::set('resolv_api_key', 'rsv_SECRET');
    Http::fake([
        'resolv.example/api/v1/tickets?*' => Http::response(['data' => [], 'meta' => ['total' => 0]]),
        'resolv.example/api/v1/applications/summary' => Http::response(['data' => []]),
        'resolv.example/api/v1/feedback*' => Http::response(['data' => []]),
    ]);
    MonitoredSystem::factory()->create(['name' => 'Unhosted', 'is_active' => true, 'resolv_application_slug' => 'other']);

    $this->actingAs($this->admin)->get(route('ops-board.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('board.systems.0.server', ['id' => $this->server->id, 'name' => 'web-01'])
            ->where('board.systems.1.server', null));
});
