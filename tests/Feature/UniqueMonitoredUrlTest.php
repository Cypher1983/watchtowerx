<?php

declare(strict_types=1);

use App\Models\Isp;
use App\Models\MonitoredSystem;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->admin = tap(User::factory()->create())->assignRole('admin');
    $this->isp = Isp::factory()->create();
});

function newSiteWithUrl(string $url, int $ispId): array
{
    return ['name' => 'New site', 'url' => $url, 'isp_id' => $ispId];
}

it('points to the deleted site when its URL is added again, so its history is kept', function () {
    MonitoredSystem::factory()->create(['name' => 'Old Shop', 'url' => 'https://93.184.216.34'])->delete();

    $this->actingAs($this->admin)
        ->post(route('monitored-sites.store'), newSiteWithUrl('https://93.184.216.34', $this->isp->id))
        ->assertSessionHasErrors(['url' => 'This URL belongs to the deleted site "Old Shop". Restore that site instead, so its history is kept.']);
});

it('rejects the URL of a site that is still monitored', function () {
    MonitoredSystem::factory()->create(['url' => 'https://93.184.216.34']);

    $this->actingAs($this->admin)
        ->post(route('monitored-sites.store'), newSiteWithUrl('https://93.184.216.34', $this->isp->id))
        ->assertSessionHasErrors(['url' => 'This URL is already being monitored.']);
});

it('lets a site keep its own URL on update', function () {
    $site = MonitoredSystem::factory()->create(['url' => 'https://93.184.216.34']);

    $this->actingAs($this->admin)->patch(route('monitored-sites.update', $site), [
        'name' => $site->name, 'url' => $site->url, 'isp_id' => $this->isp->id,
    ])->assertSessionHasNoErrors();
});
