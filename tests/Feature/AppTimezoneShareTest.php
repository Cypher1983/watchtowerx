<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

it('tells every page which timezone to show dates in', function () {
    config(['app.timezone' => 'Africa/Johannesburg']);
    $this->seed(RolePermissionSeeder::class);

    $this->actingAs(tap(User::factory()->create())->assignRole('viewer'))
        ->get(route('monitored-sites.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('appTimezone', 'Africa/Johannesburg'));
});
