<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->system = MonitoredSystem::factory()->create();
});

function userWithRole(string $role): User
{
    return tap(User::factory()->create())->assignRole($role);
}

it('lets managers restore but not force delete monitored systems', function () {
    $manager = userWithRole('manager');

    expect($manager->can('restore', $this->system))->toBeTrue()
        ->and($manager->can('forceDelete', $this->system))->toBeFalse();
});

it('lets admins force delete monitored systems', function () {
    expect(userWithRole('admin')->can('forceDelete', $this->system))->toBeTrue();
});

it('requires regenerate beacon tokens permission to rotate an api token', function () {
    $this->system->generateApiToken();
    $original = $this->system->fresh()->api_token;

    $user = User::factory()->create();
    $user->givePermissionTo(['view monitored systems', 'update monitored systems']);

    $this->actingAs($user)
        ->post(route('monitored-sites.regenerate-api-token', $this->system))
        ->assertForbidden();
    expect($this->system->fresh()->api_token)->toBe($original);

    $user->givePermissionTo('regenerate beacon tokens');

    $this->actingAs($user)
        ->post(route('monitored-sites.regenerate-api-token', $this->system))
        ->assertRedirect(route('monitored-sites.edit', $this->system->id));
    expect($this->system->fresh()->api_token)->not->toBe($original);
});

it('tells the edit page whether the user may regenerate the token', function () {
    $user = User::factory()->create();
    $user->givePermissionTo(['view monitored systems', 'update monitored systems']);

    $this->actingAs($user)
        ->get(route('monitored-sites.edit', $this->system))
        ->assertInertia(fn ($page) => $page->where('canRegenerateApiToken', false));

    $this->actingAs(userWithRole('manager'))
        ->get(route('monitored-sites.edit', $this->system))
        ->assertInertia(fn ($page) => $page->where('canRegenerateApiToken', true));
});

it('does not let viewers restore or force delete monitored systems', function () {
    $viewer = userWithRole('viewer');

    expect($viewer->can('restore', $this->system))->toBeFalse()
        ->and($viewer->can('forceDelete', $this->system))->toBeFalse();
});
