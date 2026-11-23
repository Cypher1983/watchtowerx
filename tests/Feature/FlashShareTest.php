<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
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

it('shares a page-level validation error as the flashed error', function () {
    $this->actingAs($this->viewer)
        ->withSession(['errors' => (new ViewErrorBag)->put('default', new MessageBag(['error' => 'Invalid setting field.']))])
        ->get(route('monitored-sites.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('flash.error', 'Invalid setting field.'));
});

it('does not treat field validation errors as the flashed error', function () {
    $this->actingAs($this->viewer)
        ->withSession(['errors' => (new ViewErrorBag)->put('default', new MessageBag(['name' => 'The name field is required.']))])
        ->get(route('monitored-sites.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('flash.error', null));
});

it('shares no messages when nothing was flashed', function () {
    $this->actingAs($this->viewer)
        ->get(route('monitored-sites.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('flash.id', null)
            ->where('flash.success', null)
            ->where('flash.error', null));
});

it('tags each flashed message with a fresh id so the toast shows it once', function () {
    $flashIdAfter = fn (): string => $this->actingAs($this->viewer)
        ->withSession(['success' => 'Saved.'])
        ->get(route('monitored-sites.index'))
        ->viewData('page')['props']['flash']['id'];

    $first = $flashIdAfter();

    expect($first)->toBeString()->not->toBeEmpty()
        ->and($flashIdAfter())->not->toBe($first);
});
