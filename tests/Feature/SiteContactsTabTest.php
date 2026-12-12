<?php

declare(strict_types=1);

use App\Models\AlertContact;
use App\Models\MonitoredSystem;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->site = MonitoredSystem::factory()->create();
    $this->site->alertContacts()->attach([
        AlertContact::create(['name' => 'Zoe Ops', 'email' => 'zoe@example.test', 'is_active' => false])->id,
        AlertContact::create(['name' => 'Ann Dev', 'email' => 'ann@example.test', 'is_active' => true])->id,
    ]);
    // Another site's contact stays off this page.
    MonitoredSystem::factory()->create()->alertContacts()
        ->attach(AlertContact::create(['name' => 'Bob Elsewhere', 'email' => 'bob@example.test'])->id);
});

it('lists the site\'s own alert contacts with their addresses for its editors', function () {
    $admin = tap(User::factory()->create())->assignRole('admin');

    $this->actingAs($admin)->get(route('monitored-sites.show', $this->site))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('canEditSite', true)
            ->where('siteContacts', [
                ['id' => AlertContact::where('name', 'Ann Dev')->value('id'), 'name' => 'Ann Dev', 'email' => 'ann@example.test', 'is_active' => true],
                ['id' => AlertContact::where('name', 'Zoe Ops')->value('id'), 'name' => 'Zoe Ops', 'email' => 'zoe@example.test', 'is_active' => false],
            ]));
});

it('names the contacts without their addresses for those who cannot edit the site', function () {
    $viewer = tap(User::factory()->create())->assignRole('viewer');

    $this->actingAs($viewer)->get(route('monitored-sites.show', $this->site))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('canEditSite', false)
            ->has('siteContacts', 2)
            ->where('siteContacts.0.name', 'Ann Dev')
            ->missing('siteContacts.0.email')
            ->missing('siteContacts.1.email'));
});
