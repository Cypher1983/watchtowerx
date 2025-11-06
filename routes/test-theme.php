<?php

use Illuminate\Support\Facades\Route;
use App\Services\SystemServices\ThemeService;

// Test route to verify theme configuration
Route::get('/test-theme', function () {
    $user = auth()->user();

    return response()->json([
        'user_logged_in' => auth()->check(),
        'user_id' => $user?->id,
        'user_theme_preference' => $user?->theme_preference,
        'current_theme' => $user ? ThemeService::getUserTheme($user) : ThemeService::getDefaultTheme(),
        'allowed_themes' => ThemeService::getAllowedThemes(),
        'theme_options' => ThemeService::getThemeOptions(),
        'config_themes' => config('theme.themes'),
        'html_class_should_be' => 'theme-' . ($user?->theme_preference ?? 'dark'),
    ], 200, [], JSON_PRETTY_PRINT);
})->middleware('auth')->name('test-theme');
