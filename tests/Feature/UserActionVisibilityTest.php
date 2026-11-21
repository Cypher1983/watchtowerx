<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->seed(RolePermissionSeeder::class));

it('offers no status or delete controls on your own row', function () {
    $admin = tap(User::factory()->create(['name' => 'Aaron Admin']))->assignRole('admin');
    $other = User::factory()->create(['name' => 'Bea Other']);

    $this->actingAs($admin)->get(route('users.index', ['search' => 'a']))
        ->assertInertia(function (AssertableInertia $page) use ($admin, $other) {
            $rows = collect($page->toArray()['props']['users']['data'])->keyBy('id');

            expect($rows[$admin->id]['can'])->toBe(['toggle_status' => false, 'delete' => false])
                ->and($rows[$other->id]['can'])->toBe(['toggle_status' => true, 'delete' => true]);
        });
});

it('tells the user page which controls apply', function () {
    $admin = tap(User::factory()->create())->assignRole('admin');
    $other = User::factory()->create();

    $this->actingAs($admin)->get(route('users.show', $admin))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('user.can.toggle_status', false)->where('user.can.delete', false));

    $this->actingAs($admin)->get(route('users.show', $other))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('user.can.toggle_status', true)->where('user.can.delete', true));
});

it('follows the permissions, not only the own-account rule', function () {
    $viewer = tap(User::factory()->create())->givePermissionTo(['view users', 'update users']);
    $other = User::factory()->create();

    $this->actingAs($viewer)->get(route('users.show', $other))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('user.can.toggle_status', true)->where('user.can.delete', false));
});
