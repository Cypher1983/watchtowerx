<?php

declare(strict_types=1);
use App\Services\SystemServices\ConfigService;

if (! function_exists('app_config')) {
    /**
     * Get application configuration value
     *
     * @param  mixed  $default
     * @return mixed
     */
    function app_config(?string $key = null, $default = null)
    {
        $configService = app(ConfigService::class);

        if ($key === null) {
            return $configService::all();
        }

        return $configService::get($key, $default);
    }
}

if (! function_exists('is_feature_enabled')) {
    /**
     * Check if a feature is enabled
     */
    function is_feature_enabled(string $key): bool
    {
        return (bool) app_config($key, false);
    }
}

if (! function_exists('toggle_app_config')) {
    /**
     * Toggle a boolean configuration value
     */
    function toggle_app_config(string $key): bool
    {
        $configService = app(ConfigService::class);

        return $configService::toggle($key);
    }
}

if (! function_exists('app_build')) {
    /**
     * The release the deployed front-end build was made from, as `npm run build`
     * wrote it to public/build/version.json. Falls back to "dev" without a build.
     *
     * @return array{version: string, commit: ?string, built_at: ?string}
     */
    function app_build(): array
    {
        return once(function (): array {
            $path = public_path('build/version.json');
            $build = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

            if (! is_array($build) || ! is_string($build['version'] ?? null) || $build['version'] === '') {
                return ['version' => 'dev', 'commit' => null, 'built_at' => null];
            }

            return [
                'version' => $build['version'],
                'commit' => is_string($build['commit'] ?? null) ? $build['commit'] : null,
                'built_at' => is_string($build['built_at'] ?? null) ? $build['built_at'] : null,
            ];
        });
    }
}

if (! function_exists('app_version')) {
    /**
     * The running release, e.g. "v3.0.0.0" (see app_build()).
     */
    function app_version(): string
    {
        return app_build()['version'];
    }
}
