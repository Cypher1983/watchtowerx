<?php

declare(strict_types=1);

use App\Models\TelegramConfig;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

// The standalone settings pages were folded into Settings tabs. Their old URLs
// keep their permission checks, then redirect to the matching tab.

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    TelegramConfig::create(['name' => 'support', 'bot_token' => '123:abc', 'chat_id' => '-100', 'is_active' => true]);
});

it('sends the old Telegram pages to the Settings Telegram tab', function (string $url) {
    $admin = tap(User::factory()->create())->assignRole('admin');

    $this->actingAs($admin)->get($url)->assertRedirect(route('settings.index', ['tab' => 'telegram']));
})->with([
    'list' => '/settings/telegram-configs',
    'old list alias' => '/settings/telegram',
    'create' => '/settings/telegram-configs/create',
    'view' => '/settings/telegram-configs/support',
    'edit' => '/settings/telegram-configs/support/edit',
]);

it('still refuses the old Telegram pages without Telegram rights', function () {
    $this->actingAs(User::factory()->create())->get('/settings/telegram-configs')->assertForbidden();
});
