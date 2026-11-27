<?php

declare(strict_types=1);

namespace App\Services\SystemServices;

use App\Models\User;
use Illuminate\Support\Facades\Config;

/**
 * Theme Service
 * 
 * Handles theme preference management for users following WatchTowerX service patterns.
 * Integrates with the theme configuration system to provide theme switching functionality.
 */
class ThemeService
{
    /**
     * Get the default theme from configuration.
     *
     * @return string
     */
    public static function getDefaultTheme(): string
    {
        return config('theme.default', 'grey');
    }

    /**
     * Get all available themes.
     *
     * @return array
     */
    public static function getAvailableThemes(): array
    {
        return config('theme.themes', []);
    }

    /**
     * Get allowed theme keys that users can select.
     *
     * @return array
     */
    public static function getAllowedThemes(): array
    {
        return config('theme.allowed', ['dark', 'light', 'grey', 'auto']);
    }

    /**
     * Get theme configuration for a specific theme.
     *
     * @param string $theme
     * @return array|null
     */
    public static function getThemeConfig(string $theme): ?array
    {
        return config("theme.themes.{$theme}");
    }

    /**
     * Check if a theme is valid/allowed.
     *
     * @param string $theme
     * @return bool
     */
    public static function isValidTheme(string $theme): bool
    {
        return in_array($theme, self::getAllowedThemes());
    }

    /**
     * Get user's current theme preference.
     *
     * @param User $user
     * @return string
     */
    public static function getUserTheme(User $user): string
    {
        return $user->theme_preference ?? self::getDefaultTheme();
    }

    /**
     * Update user's theme preference.
     *
     * @param User $user
     * @param string $theme
     * @return bool
     */
    public static function setUserTheme(User $user, string $theme): bool
    {
        if (!self::isValidTheme($theme)) {
            return false;
        }

        return $user->update(['theme_preference' => $theme]);
    }

    /**
     * Get theme options formatted for frontend select/dropdown.
     *
     * @return array
     */
    public static function getThemeOptions(): array
    {
        $themes = self::getAvailableThemes();
        $allowed = self::getAllowedThemes();
        $options = [];

        foreach ($allowed as $key) {
            if (isset($themes[$key])) {
                $options[] = [
                    'value' => $key,
                    'label' => $themes[$key]['name'],
                    'description' => $themes[$key]['description'],
                    'icon' => self::getThemeIcon($key),
                ];
            }
        }

        return $options;
    }

    /**
     * Get icon identifier for a theme (for frontend rendering).
     *
     * @param string $theme
     * @return string
     */
    private static function getThemeIcon(string $theme): string
    {
        return match ($theme) {
            'dark' => 'moon',
            'light' => 'sun',
            'grey' => 'squares',
            'auto' => 'computer',
            default => 'palette',
        };
    }

    /**
     * Get CSS class prefix for theme.
     *
     * @param string $theme
     * @return string
     */
    public static function getThemeClass(string $theme): string
    {
        return "theme-{$theme}";
    }

    /**
     * Resolve actual theme (handles 'auto' preference).
     * This is a placeholder - actual resolution happens on frontend.
     *
     * @param string $preference
     * @return string
     */
    public static function resolveTheme(string $preference): string
    {
        // Auto theme resolution happens on the frontend based on system preference
        // Return 'auto' as-is, let the frontend handle it
        return $preference;
    }
}
