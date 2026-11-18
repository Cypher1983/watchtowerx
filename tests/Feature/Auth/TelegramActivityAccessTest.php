<?php

declare(strict_types=1);

use App\Models\TelegramActivity;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

it('authorizes telegram activity with view telegram activity, not monitored systems', function () {
    $activity = TelegramActivity::create(['message_text' => 'Site down', 'sent_at' => now()]);

    $user = User::factory()->create();
    $user->givePermissionTo('view monitored systems');

    $this->actingAs($user)->get(route('telegram-activity'))->assertForbidden();
    $this->actingAs($user)->get(route('telegram-activity.show', $activity))->assertForbidden();

    $user->givePermissionTo('view telegram activity');

    $this->actingAs($user)->get(route('telegram-activity'))->assertOk();
    $this->actingAs($user)->get(route('telegram-activity.show', $activity))->assertOk();
});
