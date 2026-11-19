<?php

declare(strict_types=1);

use App\Jobs\SendSiteUpAlertJob;
use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemBeaconError;
use App\Models\User;
use App\Services\MonitoredSystemServices\UrlMonitorService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    Queue::fake();
    $this->seed(RolePermissionSeeder::class);
    $this->admin = tap(User::factory()->create())->assignRole('admin');
});

it('closes an open silence when a system is deactivated', function () {
    $system = MonitoredSystem::factory()->create(['is_active' => true, 'beacon_online' => false]);
    $silence = MonitoredSystemBeaconError::factory()->silence(9)->create(['monitored_system_id' => $system->id]);

    $this->actingAs($this->admin)->patch(route('monitored-sites.toggle-active', $system))->assertRedirect();

    expect($system->fresh()->is_active)->toBeFalse()
        ->and($silence->fresh()->resolved_at)->not->toBeNull()
        ->and($system->activeLogs()->count())->toBe(1);
});

it('resets stale monitoring state on reactivation and sends no spurious up alert', function () {
    // Mirrors prod system 7: deactivated while down with 29 HTTP failures.
    $system = MonitoredSystem::factory()->create([
        'url' => 'https://reactivated.example.test',
        'is_active' => false,
        'enable_cron_monitoring' => true,
        'http_checks_enabled' => true,
        'http_online' => false,
        'is_online' => false,
        'status' => 'Down',
        'consecutive_failures' => 29,
        'last_alert_sent_at' => now()->subDays(30),
    ]);

    $this->actingAs($this->admin)->patch(route('monitored-sites.toggle-active', $system))->assertRedirect();

    $fresh = $system->fresh();
    expect($fresh->is_active)->toBeTrue()
        ->and($fresh->status)->toBe('Up')
        ->and($fresh->http_online)->toBeNull()
        ->and($fresh->consecutive_failures)->toBe(0)
        ->and($fresh->last_alert_sent_at)->toBeNull();

    Http::fake(['reactivated.example.test*' => Http::response('', 200)]);
    app(UrlMonitorService::class)->monitorSite($fresh);

    Queue::assertNotPushed(SendSiteUpAlertJob::class);
});
