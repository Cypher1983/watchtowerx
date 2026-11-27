<?php

declare(strict_types=1);

use App\Models\Isp;
use App\Models\MonitoredSystem;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

it('lists the sites an ISP carries, down first, with their status strips after', function () {
    $this->seed(RolePermissionSeeder::class);
    $isp = Isp::factory()->create();
    $up = MonitoredSystem::factory()->create(['isp_id' => $isp->id, 'name' => 'Alpha', 'is_active' => true, 'is_online' => true]);
    $down = MonitoredSystem::factory()->create(['isp_id' => $isp->id, 'name' => 'Zulu', 'is_active' => true, 'is_online' => false]);
    MonitoredSystem::factory()->create(['isp_id' => $isp->id, 'name' => 'Gone'])->delete();
    MonitoredSystem::factory()->create(['name' => 'Elsewhere']);

    $this->actingAs(tap(User::factory()->create())->assignRole('viewer'))
        ->get(route('isps.show', $isp))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('sites', fn ($sites) => collect($sites)->pluck('name')->all() === ['Zulu', 'Alpha'])
            ->missing('dailyStatus')
            ->loadDeferredProps(fn (AssertableInertia $reload) => $reload
                ->has("dailyStatus.{$down->id}", 30)
                ->has("dailyStatus.{$up->id}", 30)));
});
