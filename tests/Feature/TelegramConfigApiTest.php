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

it('deletes a config through the settings API by name', function () {
    $user = tap(User::factory()->create())->givePermissionTo(['view telegram settings', 'delete telegram settings']);

    $this->actingAs($user)->deleteJson(route('api.settings.telegram-configs.delete'), ['name' => 'support'])
        ->assertOk()
        ->assertJson(['message' => 'Telegram configuration deleted successfully']);

    expect(TelegramConfig::where('name', 'support')->exists())->toBeFalse();
});

it('refuses the API delete without delete rights', function () {
    $user = tap(User::factory()->create())->givePermissionTo('view telegram settings');

    $this->actingAs($user)->deleteJson(route('api.settings.telegram-configs.delete'), ['name' => 'support'])
        ->assertForbidden();

    expect(TelegramConfig::where('name', 'support')->exists())->toBeTrue();
});
