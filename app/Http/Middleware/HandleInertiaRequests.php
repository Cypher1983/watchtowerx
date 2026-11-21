<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;
use App\Services\SystemServices\ConfigService;
use App\Services\SystemServices\ThemeService;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user,
            ],
            // Share application configurations globally
            'appConfig' => ConfigService::all(),
            'configMeta' => ConfigService::getMetadata(),
            // Share theme configuration
            'theme' => [
                'current' => $user ? ThemeService::getUserTheme($user) : ThemeService::getDefaultTheme(),
                'options' => ThemeService::getThemeOptions(),
                'default' => ThemeService::getDefaultTheme(),
            ],
            'flash' => [
                'message'     => session('message'),
                'error'       => session('error'),
                'newApiToken' => session('newApiToken'),
            ],
        ];
    }
}
