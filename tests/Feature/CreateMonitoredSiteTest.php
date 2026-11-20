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

it('saves the monitoring choices and shows a beacon system its token once', function () {
    $response = $this->actingAs($this->admin)->followingRedirects()->post(route('monitored-sites.store'), [
        'name' => 'On-prem ERP',
        'url' => 'http://10.20.30.40', // never probed, so an internal address is fine
        'isp_id' => $this->isp->id,
        'verify_ssl' => false,
        'http_checks_enabled' => false,
        'enable_beaconx_monitoring' => true,
        'beacon_alerts_enabled' => false,
        'db_type' => 'mysql',
    ]);

    $site = MonitoredSystem::where('name', 'On-prem ERP')->sole();
    $token = $response->viewData('page')['props']['apiToken'];

    expect($site)
        ->verify_ssl->toBeFalse()
        ->http_checks_enabled->toBeFalse()
        ->enable_beaconx_monitoring->toBeTrue()
        ->beacon_alerts_enabled->toBeFalse()
        ->db_type->toBe('mysql')
        ->and($response->viewData('page')['component'])->toBe('MonitoredSites/Edit')
        ->and($site->hasValidToken($token))->toBeTrue();
});

it('creates an HTTP-checked site by default and still requires a public URL for it', function () {
    $this->actingAs($this->admin)->post(route('monitored-sites.store'), [
        'name' => 'Internal', 'url' => 'http://10.20.30.40', 'isp_id' => $this->isp->id,
    ])->assertSessionHasErrors('url');

    $this->actingAs($this->admin)->post(route('monitored-sites.store'), [
        'name' => 'Public', 'url' => 'https://93.184.216.34', 'isp_id' => $this->isp->id,
    ])->assertRedirectToRoute('monitored-sites.index');

    expect(MonitoredSystem::where('name', 'Public')->sole())
        ->http_checks_enabled->toBeTrue()
        ->enable_beaconx_monitoring->toBeFalse()
        ->verify_ssl->toBeTrue();
});
