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
    $this->site = MonitoredSystem::factory()->create(['isp_id' => $this->isp->id, 'url' => 'https://93.184.216.34']);
    $this->form = fn (array $extra = []) => [
        'name' => $this->site->name, 'url' => 'https://93.184.216.34', 'isp_id' => $this->isp->id, 'is_active' => '1', ...$extra,
    ];
});

it('saves a site\'s extra outage email CCs sent as a separated string', function () {
    $this->actingAs($this->admin)
        ->patch(route('monitored-sites.update', $this->site), ($this->form)(['isp_cc_emails' => "client@customer.example; it@customer.example\n"]))
        ->assertSessionHasNoErrors();

    expect($this->site->fresh()->isp_cc_emails)->toBe(['client@customer.example', 'it@customer.example']);
});

it('keeps the CCs when the form leaves them out, and clears them when sent empty', function () {
    $this->site->update(['isp_cc_emails' => ['client@customer.example']]);

    $this->actingAs($this->admin)->patch(route('monitored-sites.update', $this->site), ($this->form)())->assertSessionHasNoErrors();
    expect($this->site->fresh()->isp_cc_emails)->toBe(['client@customer.example']);

    $this->actingAs($this->admin)->patch(route('monitored-sites.update', $this->site), ($this->form)(['isp_cc_emails' => '']))->assertSessionHasNoErrors();
    expect($this->site->fresh()->isp_cc_emails)->toBeNull();
});

it('refuses an address that is not an email', function () {
    $this->actingAs($this->admin)
        ->patch(route('monitored-sites.update', $this->site), ($this->form)(['isp_cc_emails' => 'client@customer.example, not-an-email']))
        ->assertSessionHasErrors(['isp_cc_emails.1' => '"not-an-email" is not a valid email address.']);
});
