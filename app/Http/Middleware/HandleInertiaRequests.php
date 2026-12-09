<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\MonitoredSystem;
use App\Services\SystemServices\ConfigService;
use App\Services\SystemServices\ThemeService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Middleware;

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
            // Every page shows dates in the app timezone, whatever the browser's is.
            'appTimezone' => config('app.timezone'),
            // The release this build came from, for the sign-in card and the footer.
            'appBuild' => app_build(),
            // Share theme configuration
            'theme' => [
                'current' => $user ? ThemeService::getUserTheme($user) : ThemeService::getDefaultTheme(),
                'options' => ThemeService::getThemeOptions(),
                'default' => ThemeService::getDefaultTheme(),
            ],
            'flash' => $this->flash(),
            // Badge on the Alerts nav item. A closure, so partial reloads skip the query.
            'openIncidents' => fn (): ?int => $user?->can('viewAny', MonitoredSystem::class)
                ? MonitoredSystem::downNow()->count()
                : null,
        ];
    }

    /**
     * One success and one error message for the layout toast, tagged with an id
     * so the toast shows each message once, even when a partial reload or the
     * browser history brings the same props back.
     *
     * @return array{id: ?string, success: ?string, error: ?string, newApiToken: ?string}
     */
    private function flash(): array
    {
        // 'message' is the older key most controllers still flash, so it counts as success.
        $success = session('success') ?? session('message');
        // withErrors(['error' => ...]) is a page-level failure with no form field to show it under.
        $error = session('error') ?? (session('errors')?->first('error') ?: null);

        return [
            'id' => ($success !== null || $error !== null) ? (string) Str::uuid() : null,
            'success' => $success,
            'error' => $error,
            'newApiToken' => session('newApiToken'),
        ];
    }
}
