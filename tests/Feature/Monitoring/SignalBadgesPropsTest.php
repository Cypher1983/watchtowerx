<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('gives the sites list the down reasons and pending state it renders as badges', function () {
    $this->seed(RolePermissionSeeder::class);
    $admin = tap(User::factory()->create())->assignRole('admin');

    MonitoredSystem::factory()->create(['name' => 'Silent agent', 'http_online' => true, 'beacon_online' => false]);
    MonitoredSystem::factory()->create(['name' => 'New agent', 'enable_beaconx_monitoring' => true, 'last_beacon_at' => null]);

    $this->actingAs($admin)->get(route('monitored-sites.index'))
        ->assertOk()
        ->assertInertia(function ($page) {
            $sites = collect($page->toArray()['props']['sites'])->keyBy('name');

            expect($sites['Silent agent']['down_sources'])->toBe(['beacon'])
                ->and($sites['New agent']['beacon_pending'])->toBeTrue();
        });
});
