<?php

declare(strict_types=1);

if (!function_exists('app_config')) {
    /**
     * Get application configuration value
     *
     * @param string|null $key
     * @param mixed $default
     * @return mixed
     */
    function app_config(?string $key = null, $default = null)
    {
        $configService = app(\App\Services\SystemServices\ConfigService::class);

        if ($key === null) {
            return $configService::all();
        }

        return $configService::get($key, $default);
    }
}

if (!function_exists('is_feature_enabled')) {
    /**
     * Check if a feature is enabled
     *
     * @param string $key
     * @return bool
     */
    function is_feature_enabled(string $key): bool
    {
        return (bool) app_config($key, false);
    }
}

if (!function_exists('toggle_app_config')) {
    /**
     * Toggle a boolean configuration value
     *
     * @param string $key
     * @return bool
     */
    function toggle_app_config(string $key): bool
    {
        $configService = app(\App\Services\SystemServices\ConfigService::class);
        return $configService::toggle($key);
    }
}
