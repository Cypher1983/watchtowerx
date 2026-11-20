<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemStatusLog;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('lists the latest status checks, newest first, on the site page', function () {
    $this->seed(RolePermissionSeeder::class);
    $viewer = tap(User::factory()->create())->assignRole('viewer');
    $site = MonitoredSystem::factory()->create();

    foreach (range(1, 12) as $minutesAgo) {
        MonitoredSystemStatusLog::factory()->for($site)->create(['checked_at' => now()->subMinutes($minutesAgo)]);
    }
    MonitoredSystemStatusLog::factory()->for($site)->down(503)->create(['checked_at' => now()]);

    $this->actingAs($viewer)->get(route('monitored-sites.show', $site))
        ->assertInertia(fn ($page) => $page->component('MonitoredSites/Show')
            ->has('site.status_logs', 10)
            ->where('site.status_logs.0.status', 'Down')
            ->where('site.status_logs.0.status_code', 503)
            ->missing('site.uptime_logs'));
});
