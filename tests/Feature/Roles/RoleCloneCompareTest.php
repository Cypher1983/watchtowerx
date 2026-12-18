<?php

declare(strict_types=1);

use App\Enums\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Access\RoleTemplates;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->admin = tap(User::factory()->create())->assignRole('admin');
    $this->viewer = Role::findByName('viewer');
    $this->manager = Role::findByName('manager');
});

it('offers templates made only of real permissions', function () {
    foreach (app(RoleTemplates::class)->all() as $template) {
        expect(array_diff($template['permissions'], Permission::values()))->toBe([]);
    }

    $this->actingAs($this->admin)->get(route('roles.create'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('RoleManagement/Create')
            ->where('templates.0.key', 'viewer')
            ->where('templates.1.key', 'operator')
            ->where('cloneOf', null));
});

it('starts a clone from the role it copies', function () {
    $this->actingAs($this->admin)->get(route('roles.create', ['from' => $this->viewer->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('cloneOf.name', 'viewer')
            ->where('cloneOf.permissions', $this->viewer->permissions()->pluck('name')->all()));
});

it('gives a 404 for a clone of a role that does not exist', function () {
    $this->actingAs($this->admin)->get(route('roles.create', ['from' => 999999]))->assertNotFound();
});

it('lets only people who may create roles clone one', function () {
    $user = User::factory()->create();
    $user->givePermissionTo(Permission::ViewRoles->value);

    $this->actingAs($user)->get(route('roles.create', ['from' => $this->viewer->id]))->assertForbidden();
    $this->actingAs($user)->get(route('roles.show', $this->viewer))
        ->assertInertia(fn (Assert $page) => $page->where('role.can_clone', false));
    $this->actingAs($this->admin)->get(route('roles.show', $this->viewer))
        ->assertInertia(fn (Assert $page) => $page->where('role.can_clone', true));
});

it('compares roles permission by permission', function () {
    $this->actingAs($this->admin)->get(route('roles.compare', ['roles' => [$this->manager->id, $this->viewer->id]]))
        ->assertOk()
        ->assertInertia(function (Assert $page) {
            $page->component('RoleManagement/Compare')
                ->where('comparison.roles.0.name', 'manager')
                ->where('comparison.roles.1.name', 'viewer')
                ->where('comparison.roles.1.only_here', 0);

            $rows = collect($page->toArray()['props']['comparison']['rows'])->keyBy('name');

            expect($rows['view isps']['granted'])->toBe([true, true])
                ->and($rows['view isps']['same'])->toBeTrue()
                ->and($rows['create isps']['granted'])->toBe([true, false])
                ->and($rows['create isps']['same'])->toBeFalse()
                ->and($rows['create users']['granted'])->toBe([false, false])
                ->and($rows['create isps']['area'])->toBe('isps')
                ->and($rows['force delete monitored systems']['area'])->toBe('monitored systems');
        });
});

it('opens the compare page with no roles picked', function () {
    $this->actingAs($this->admin)->get(route('roles.compare'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('comparison.roles', [])->has('allRoles', 3));
});

it('refuses more roles than fit, repeats and unknown roles', function () {
    $ids = Role::pluck('id')->all();
    $extra = collect(['a', 'b'])->map(fn ($name) => Role::create(['name' => $name, 'guard_name' => 'web'])->id)->all();

    $this->actingAs($this->admin)->get(route('roles.compare', ['roles' => [...$ids, ...$extra]]))->assertRedirect();
    $this->actingAs($this->admin)->get(route('roles.compare', ['roles' => [$ids[0], $ids[0]]]))->assertRedirect();
    $this->actingAs($this->admin)->get(route('roles.compare', ['roles' => [$ids[0], 999999]]))->assertNotFound();
});

it('keeps the compare page from people who may not see roles', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('roles.compare', ['roles' => [$this->manager->id, $this->viewer->id]]))
        ->assertForbidden();
});
