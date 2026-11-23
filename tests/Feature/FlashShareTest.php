<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->viewer = tap(User::factory()->create())->assignRole('viewer');
});

it('shares a flashed success message with every page', function (string $key) {
    $this->actingAs($this->viewer)
        ->withSession([$key => 'Saved.'])
        ->get(route('monitored-sites.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('flash.success', 'Saved.'));
})->with(['success', 'message']);

it('shares a flashed error message with every page', function () {
    $this->actingAs($this->viewer)
        ->withSession(['error' => 'Something failed.'])
        ->get(route('monitored-sites.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('flash.error', 'Something failed.'));
});

it('shares no messages when nothing was flashed', function () {
    $this->actingAs($this->viewer)
        ->get(route('monitored-sites.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('flash.success', null)
            ->where('flash.error', null));
});
