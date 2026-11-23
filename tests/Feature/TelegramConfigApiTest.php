<?php

declare(strict_types=1);

use App\Models\TelegramConfig;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    TelegramConfig::create(['name' => 'support', 'bot_token' => '123:abc', 'chat_id' => '-100', 'is_active' => true]);
});

it('lets a non-admin with update rights edit a config through the settings API', function () {
    $user = tap(User::factory()->create())->givePermissionTo(['view telegram settings', 'update telegram settings']);

    $this->actingAs($user)
        ->patchJson(route('api.settings.telegram-configs.update'), ['name' => 'support', 'description' => 'Support desk'])
        ->assertOk();

    expect(TelegramConfig::getByName('support')->description)->toBe('Support desk');
});

it('refuses the API update without update rights', function () {
    $user = tap(User::factory()->create())->givePermissionTo('view telegram settings');

    $this->actingAs($user)
        ->patchJson(route('api.settings.telegram-configs.update'), ['name' => 'support', 'description' => 'x'])
        ->assertForbidden();
});

it('deletes a config through the Inertia destroy route by name', function () {
    $user = tap(User::factory()->create())->givePermissionTo(['view telegram settings', 'delete telegram settings']);

    $this->actingAs($user)->delete(route('settings.telegram-configs.destroy', 'support'))
        ->assertRedirectToRoute('settings.telegram-configs.index');

    expect(TelegramConfig::where('name', 'support')->exists())->toBeFalse();
});

it('reports a deleted config as a success message for the toast', function () {
    $admin = tap(User::factory()->create())->assignRole('admin');

    $this->actingAs($admin)
        ->delete(route('settings.telegram-configs.destroy', 'support'))
        ->assertRedirect(route('settings.telegram-configs.index'))
        ->assertSessionHas('success', 'Telegram configuration deleted successfully');
});
