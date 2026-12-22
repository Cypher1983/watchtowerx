<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

it('sends guests to the login page', function () {
    $this->get(route('help.index'))->assertRedirect(route('login'));
});

it('opens for a signed-in user without any special permission', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('help.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Help/Index'));
});

it('opens for an administrator', function () {
    $admin = tap(User::factory()->create())->assignRole('admin');

    $this->actingAs($admin)
        ->get(route('help.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Help/Index'));
});

it('is the same page for everyone, so guides are chosen in the browser by permission', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('help.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Help/Index')
            ->where('auth.user.can.updateSystemSettings', false)
            ->where('auth.user.can.manageServers', false));
});
