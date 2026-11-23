<?php

declare(strict_types=1);

use App\Models\AlertContact;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

it('requires view alert contacts to list contacts', function () {
    $user = User::factory()->create();
    $user->givePermissionTo('view system settings');

    $this->actingAs($user)->get(route('settings.contacts.index'))->assertForbidden();

    $user->givePermissionTo('view alert contacts');

    $this->actingAs($user)->get(route('settings.contacts.index'))
        ->assertRedirect(route('settings.index', ['tab' => 'email']));
});

it('requires manage alert contacts to change contacts', function () {
    $contact = AlertContact::create(['name' => 'Ops', 'email' => 'ops@example.com', 'is_active' => true]);

    $user = User::factory()->create();
    $user->givePermissionTo(['view alert contacts', 'update system settings']);

    $this->actingAs($user)
        ->post(route('settings.contacts.store'), ['name' => 'New', 'email' => 'new@example.com'])
        ->assertForbidden();
    $this->actingAs($user)
        ->patch(route('settings.contacts.toggle-active', $contact))
        ->assertForbidden();
    $this->actingAs($user)
        ->delete(route('settings.contacts.destroy', $contact))
        ->assertForbidden();

    $user->givePermissionTo('manage alert contacts');

    $this->actingAs($user)
        ->post(route('settings.contacts.store'), ['name' => 'New', 'email' => 'new@example.com'])
        ->assertRedirect();
    expect(AlertContact::where('email', 'new@example.com')->exists())->toBeTrue();
});
