<?php

declare(strict_types=1);

use App\Models\User;
use App\Services\SystemServices\ThemeService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('starts new users on the grey theme', function () {
    $user = User::factory()->create()->fresh();

    expect($user->theme_preference)->toBe('grey')
        ->and(ThemeService::getUserTheme($user))->toBe('grey');
});

it('keeps the theme a user picked', function () {
    $user = User::factory()->create(['theme_preference' => 'dark'])->fresh();

    expect(ThemeService::getUserTheme($user))->toBe('dark');
});

it('lets a user without settings access change their own theme', function () {
    $user = User::factory()->create(['theme_preference' => 'grey']);

    expect($user->can('view-system-settings'))->toBeFalse();

    $this->actingAs($user)
        ->from(route('profile.edit'))
        ->patch(route('settings.update-theme'), ['theme' => 'light'])
        ->assertRedirect(route('profile.edit'))
        ->assertSessionHasNoErrors();

    expect($user->fresh()->theme_preference)->toBe('light');
});
