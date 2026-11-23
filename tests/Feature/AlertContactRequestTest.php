<?php

declare(strict_types=1);

use App\Models\AlertContact;
use App\Models\MonitoredSystem;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->contact = AlertContact::create(['name' => 'Ops', 'email' => 'ops@example.com', 'is_active' => true]);
});

it('refuses an update without access before validating the input', function () {
    $user = tap(User::factory()->create())->givePermissionTo('view alert contacts');

    $this->actingAs($user)->patch(route('settings.contacts.update', $this->contact), [])->assertForbidden();
});

it('validates an update and syncs the contact to the chosen systems', function () {
    $user = tap(User::factory()->create())->givePermissionTo(['view alert contacts', 'manage alert contacts']);
    $systems = MonitoredSystem::factory()->count(2)->create();

    $this->actingAs($user)->patch(route('settings.contacts.update', $this->contact), ['name' => 'Ops'])
        ->assertSessionHasErrors('email');

    $this->actingAs($user)->patch(route('settings.contacts.update', $this->contact), [
        'name' => 'Ops team', 'email' => 'team@example.com', 'monitored_system_ids' => $systems->pluck('id')->all(),
    ])->assertSessionHasNoErrors()->assertSessionHas('success', 'Contact updated.');

    expect($this->contact->fresh()->email)->toBe('team@example.com')
        ->and($this->contact->monitoredSystems()->pluck('monitored_systems.id')->sort()->values()->all())
        ->toBe($systems->pluck('id')->sort()->values()->all());
});
