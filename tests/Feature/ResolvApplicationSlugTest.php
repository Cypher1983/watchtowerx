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

it('links a new site to a Resolv application', function () {
    $this->actingAs($this->admin)->post(route('monitored-sites.store'), [
        'name' => 'Payments API',
        'url' => 'https://93.184.216.34',
        'isp_id' => $this->isp->id,
        'resolv_application_slug' => 'payments-api',
    ])->assertSessionHasNoErrors();

    expect(MonitoredSystem::where('name', 'Payments API')->sole()->resolv_application_slug)->toBe('payments-api');
});

it('changes and clears the link when a site is updated', function () {
    $site = MonitoredSystem::factory()->create(['isp_id' => $this->isp->id, 'resolv_application_slug' => 'old-app']);
    $payload = ['name' => $site->name, 'url' => 'https://93.184.216.35', 'isp_id' => $this->isp->id];

    $this->actingAs($this->admin)->patch(route('monitored-sites.update', $site), [...$payload, 'resolv_application_slug' => 'new-app'])
        ->assertSessionHasNoErrors();
    expect($site->fresh()->resolv_application_slug)->toBe('new-app');

    $this->actingAs($this->admin)->patch(route('monitored-sites.update', $site), [...$payload, 'resolv_application_slug' => ''])
        ->assertSessionHasNoErrors();
    expect($site->fresh()->resolv_application_slug)->toBeNull();
});

it('lets several systems share one application', function () {
    MonitoredSystem::factory()->create(['isp_id' => $this->isp->id, 'resolv_application_slug' => 'payments-api']);

    $this->actingAs($this->admin)->post(route('monitored-sites.store'), [
        'name' => 'Payments API server',
        'url' => 'https://93.184.216.36',
        'isp_id' => $this->isp->id,
        'resolv_application_slug' => 'payments-api',
    ])->assertSessionHasNoErrors();

    expect(MonitoredSystem::where('resolv_application_slug', 'payments-api')->count())->toBe(2);
});

it('rejects a slug Resolv could not have made', function (string $slug) {
    $this->actingAs($this->admin)->post(route('monitored-sites.store'), [
        'name' => 'Payments API',
        'url' => 'https://93.184.216.34',
        'isp_id' => $this->isp->id,
        'resolv_application_slug' => $slug,
    ])->assertSessionHasErrors('resolv_application_slug');
})->with([
    'capitals' => ['Payments-API'],
    'spaces' => ['payments api'],
    'double dash' => ['payments--api'],
    'too long' => [str_repeat('a', 101)],
]);
