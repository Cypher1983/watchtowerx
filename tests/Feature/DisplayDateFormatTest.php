<?php

declare(strict_types=1);

use App\Models\Role;
use App\Models\TelegramActivity;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-11-21 14:05:00'); // before seeding, so the roles carry this time
    $this->seed(RolePermissionSeeder::class);
    $this->admin = tap(User::factory()->create())->assignRole('admin');
});

it('formats server-side dates the way useDateTime does', function () {
    $user = User::factory()->create(['created_at' => now(), 'updated_at' => now()]);

    $this->actingAs($this->admin)->get(route('users.show', $user))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('user.created_at', '21 Nov 2026 14:05')
            ->where('user.updated_at', '21 Nov 2026 14:05'));

    $this->actingAs($this->admin)->get(route('roles.show', Role::findByName('viewer')))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('role.created_at', '21 Nov 2026 14:05'));
});

it('formats list dates as a plain date', function () {
    User::factory()->create(['name' => 'Zed', 'created_at' => now()]);

    $this->actingAs($this->admin)->get(route('users.index', ['search' => 'Zed']))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('users.data.0.created_at', '21 Nov 2026'));
});

it('formats the Telegram activity time like every other page', function () {
    $activity = TelegramActivity::create(['message_text' => 'Hello', 'sent_at' => now()]);

    $this->actingAs($this->admin)->get(route('telegram-activity.show', $activity))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('activity.formatted_sent_at', '21 Nov 2026 14:05'));
});
