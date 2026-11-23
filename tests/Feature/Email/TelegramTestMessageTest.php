<?php

declare(strict_types=1);

use App\Models\TelegramConfig;
use App\Models\User;
use App\Services\TelegramService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->admin = tap(User::factory()->create())->assignRole('admin');
    TelegramConfig::create(['name' => 'support', 'bot_token' => '123:abc', 'chat_id' => '-100', 'is_active' => true]);
});

function fakeTelegramSend(array $result): void
{
    test()->mock(TelegramService::class, function ($mock) use ($result) {
        $mock->shouldReceive('escapeMarkdownV2')->andReturnUsing(fn (string $text) => $text);
        $mock->shouldReceive('sendMessageByConfig')->once()->andReturn($result);
    });
}

it('reports a sent test message as a success for the toast', function () {
    fakeTelegramSend(['success' => true]);

    $this->actingAs($this->admin)
        ->post(route('settings.email-test.telegram'), ['config_name' => 'support', 'message_type' => 'site-up'])
        ->assertSessionHas('success', "Message sent via 'support'.");
});

it('reports a failed test message as an error for the toast', function () {
    fakeTelegramSend(['success' => false, 'error' => 'chat not found']);

    $this->actingAs($this->admin)
        ->post(route('settings.email-test.telegram'), ['config_name' => 'support', 'message_type' => 'site-up'])
        ->assertSessionHas('error', 'chat not found');
});
