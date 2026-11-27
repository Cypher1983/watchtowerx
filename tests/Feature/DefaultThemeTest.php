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
