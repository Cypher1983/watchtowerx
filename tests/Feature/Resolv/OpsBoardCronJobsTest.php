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

    $this->system = MonitoredSystem::factory()->create([
        'name' => 'Payments API', 'is_active' => true, 'resolv_application_slug' => 'payments-api',
    ]);

    $this->board = fn () => $this->actingAs($this->admin)->get(route('ops-board.index'))->assertOk();
});

it('lists the cron jobs that need attention on the system tile', function () {
    foreach ([
        ['name' => 'sync', 'status' => 'success'],
        ['name' => 'reports', 'status' => 'success', 'overdue' => true],
        ['name' => 'backup', 'status' => 'failed'],
        ['name' => 'import', 'status' => 'running'],
    ] as $job) {
        $this->system->cronJobs()->create($job + ['last_reported_at' => now()]);
    }

    ($this->board)()->assertInertia(fn (Assert $page) => $page
        ->where('board.systems.0.cron', [
            'total' => 4,
            'problems' => [
                ['name' => 'backup', 'problem' => 'failed'],
                ['name' => 'reports', 'problem' => 'overdue'],
            ],
        ]));
});

it('sends no cron summary for a system that reports no cron jobs', function () {
    ($this->board)()->assertInertia(fn (Assert $page) => $page->where('board.systems.0.cron', null));
});
