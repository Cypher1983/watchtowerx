<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

function acknowledgeableDownSite(): MonitoredSystem
{
    return MonitoredSystem::factory()->create([
        'is_active' => true,
        'is_online' => false,
        'status' => 'Down',
        'last_downtime_at' => now()->subMinutes(10),
    ]);
}

it('records who acknowledged a down site and when', function () {
    $admin = tap(User::factory()->create())->assignRole('admin');
    $site = acknowledgeableDownSite();

    $this->actingAs($admin)
        ->post(route('monitored-sites.acknowledge', $site))
        ->assertRedirect()
        ->assertSessionHas('success');

    $site->refresh();
    expect($site->outage_acknowledged_by)->toBe($admin->id)
        ->and($site->outage_acknowledged_at)->not->toBeNull()
        ->and($site->isOutageAcknowledged())->toBeTrue();
});

it('does not let a viewer acknowledge', function () {
    $viewer = tap(User::factory()->create())->assignRole('viewer');
    $site = acknowledgeableDownSite();

    $this->actingAs($viewer)
        ->post(route('monitored-sites.acknowledge', $site))
        ->assertForbidden();

    expect($site->refresh()->outage_acknowledged_at)->toBeNull();
});

it('refuses to acknowledge a site that is up', function () {
    $admin = tap(User::factory()->create())->assignRole('admin');
    $site = MonitoredSystem::factory()->create(['is_active' => true, 'is_online' => true, 'status' => 'Up']);

    $this->actingAs($admin)
        ->post(route('monitored-sites.acknowledge', $site))
        ->assertSessionHas('error');

    expect($site->refresh()->outage_acknowledged_at)->toBeNull();
});

it('does not carry an acknowledgement over to the next outage', function () {
    $admin = tap(User::factory()->create())->assignRole('admin');
    $site = acknowledgeableDownSite();
    $site->acknowledgeOutage($admin);

    // Recovers, then goes down again later.
    $this->travel(1)->hours();
    $site->forceFill(['last_downtime_at' => now()])->save();

    expect($site->refresh()->isOutageAcknowledged())->toBeFalse();
});

it('tells both site pages who acknowledged the outage', function () {
    $admin = tap(User::factory()->create(['name' => 'Sam Admin']))->assignRole('admin');
    $site = acknowledgeableDownSite();
    $site->acknowledgeOutage($admin);

    $this->actingAs($admin)->get(route('monitored-sites.show', $site))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('site.outage_acknowledged', true)
            ->where('site.outage_acknowledged_by_name', 'Sam Admin'));

    $this->actingAs($admin)->get(route('monitored-sites.dashboard', $site->id))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('systems.0.outage_acknowledged', true)
            ->where('systems.0.outage_acknowledged_by_name', 'Sam Admin'));
});
