<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\Environment;
use App\Http\Requests\TelegramAlertRoutesRequest;
use App\Models\AlertContact;
use App\Models\EnvironmentAlertPolicy;
use App\Models\MonitoredSystem;
use App\Models\ScheduledTask;
use App\Models\User;
use App\Services\GitHub\GitHubClient;
use App\Services\MonitoredSystemServices\AlertPolicy;
use App\Services\SystemServices\ConfigService;
use App\Services\SystemServices\SelfHealthService;
use App\Services\SystemServices\TelegramConfigService;
use App\Services\SystemServices\ThemeService;
use App\Services\TelegramAlertRouter;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SettingsController extends Controller
{
    /** A GitHub organisation login: letters, digits and single hyphens, at most 39 characters. */
    private const GITHUB_ORGANISATION_PATTERN = '/^[A-Za-z0-9](?:[A-Za-z0-9]|-(?=[A-Za-z0-9])){0,38}$/';

    /** A GitHub App's .pem key is under 4 KB; anything far bigger isn't one. */
    private const GITHUB_PRIVATE_KEY_MAX_KB = 16;

    /** The longest quiet spell the Ops Board TV waits before showing its clock: a day. */
    private const OPS_BOARD_IDLE_MAX_MINUTES = 1440;

    /** The longest an outage may wait for an acknowledgement before the page: a day. */
    private const ESCALATE_AFTER_MAX_MINUTES = 1440;

    /**
     * Display the main settings page.
     */
    public function index(): Response
    {
        // Check if user can view system settings
        Gate::authorize('view-system-settings');

        $tab = request()->query('tab', 'general');
        $mailer = config('mail.default');

        return Inertia::render('Settings/Hub', [
            'initialTab' => $tab,
            'contacts' => AlertContact::with('monitoredSystems:id,name')->orderBy('name')->get(),
            'systems' => MonitoredSystem::select('id', 'name', 'url')->orderBy('name')->get(),
            'mailer' => $mailer,
            'mailerHost' => config("mail.mailers.{$mailer}.host", 'n/a'),
            'telegramConfigs' => TelegramConfigService::getForFrontend(),
            // WatchTowerX's own scheduler and queue (System health card).
            'selfHealth' => app(SelfHealthService::class)->report(),
            // Telegram, email and TV sound per environment (Alerts by environment).
            'environmentAlertPolicies' => app(AlertPolicy::class)->all(),
            // The Telegram channel each type of alert goes to (Channels by alert type).
            'telegramAlertRoutes' => app(TelegramAlertRouter::class)->all(),
            // Who escalations page now (Alerts by environment); users opt in on their profile.
            'onCallUsers' => User::active()->where('on_call', true)->orderBy('name')->pluck('name'),
            'tasks' => ScheduledTask::withTrashed()->orderBy('task_name')->get(),
            // The task form picks from these; store/update enforce the same list.
            'allowedCommands' => ScheduledTask::ALLOWED_COMMANDS,
            'taskOutput' => session('task_output'),
            'taskSuccess' => session('task_success'),
            'taskName' => session('task_name'),
        ]);
    }

    /**
     * Generic method to toggle any boolean setting
     */
    private function toggleSetting(string $field, string $settingName)
    {
        $success = ConfigService::toggle($field);

        if (! $success) {
            return redirect()->back()->withErrors(['error' => 'Invalid setting field.']);
        }

        return redirect()->back()->with('success', $settingName.' setting updated.');
    }

    /**
     * Toggle email notifications setting
     */
    public function toggleEmail(): RedirectResponse
    {
        Gate::authorize('update-system-settings');

        return $this->toggleSetting('send_monitored_site_email', 'Email notification');
    }

    /**
     * Toggle telegram notifications setting
     */
    public function toggleNotifications(): RedirectResponse
    {
        Gate::authorize('update-system-settings');

        return $this->toggleSetting('send_monitored_site_notifications', 'Telegram notification');
    }

    /**
     * Save the Monitoring card: the alerts channel, the URL check timeout, the
     * beacon silence threshold and the resource alert levels, all or none.
     */
    public function updateMonitoringDefaults(Request $request): RedirectResponse
    {
        Gate::authorize('update-system-settings');

        $validated = $request->validate([
            'monitoring_telegram_config_id' => ['nullable', 'integer', Rule::exists('telegram_configs', 'id')->where('is_active', true)],
            'url_monitor_timeout_seconds' => ['required', 'integer', 'min:1', 'max:120'],
            'beacon_silence_threshold_minutes' => ['required', 'integer', 'min:1', 'max:60'],
            'resource_alert_thresholds' => ['required', 'array', 'min:1', 'max:10'],
            'resource_alert_thresholds.*' => ['integer', 'min:1', 'max:99'],
        ]);

        $thresholds = array_values(array_unique(array_map('intval', $validated['resource_alert_thresholds'])));
        sort($thresholds);

        $success = ConfigService::setMany([
            'monitoring_telegram_config_id' => $validated['monitoring_telegram_config_id'] ?? null,
            'url_monitor_timeout_seconds' => (int) $validated['url_monitor_timeout_seconds'],
            'beacon_silence_threshold_minutes' => (int) $validated['beacon_silence_threshold_minutes'],
            'resource_alert_thresholds' => $thresholds,
        ]);

        if (! $success) {
            return redirect()->back()->withErrors(['monitoring' => 'Failed to update the monitoring settings.']);
        }

        return redirect()->back()->with('success', 'Monitoring settings updated.');
    }

    /**
     * Switch one environment's alert channels (Telegram, email and the TV's
     * sounds), pick the Telegram channel its alerts go to, and set its quiet hours.
     */
    public function updateEnvironmentAlertPolicy(Request $request, Environment $environment): RedirectResponse
    {
        Gate::authorize('update-system-settings');

        $validated = $request->validate([
            'telegram' => ['required', 'boolean'],
            'email' => ['required', 'boolean'],
            'sound' => ['required', 'boolean'],
            // Whether this environment's ISPs set to automatic are emailed about outages.
            'isp_email' => ['sometimes', 'boolean'],
            // Left out by the switches; sent by the channel picker. Null: the monitoring alerts channel.
            'telegram_config_id' => ['sometimes', 'nullable', 'integer', Rule::exists('telegram_configs', 'id')->where('is_active', true)],
            // Quiet hours: both times or neither, in the app's timezone; may cross midnight.
            'quiet_from' => ['sometimes', 'nullable', 'date_format:H:i', 'required_with:quiet_until'],
            'quiet_until' => ['sometimes', 'nullable', 'date_format:H:i', 'required_with:quiet_from', 'different:quiet_from'],
            // Minutes an outage may go unacknowledged before the people on call are paged; null: never.
            'escalate_after_minutes' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:'.self::ESCALATE_AFTER_MAX_MINUTES],
        ]);

        EnvironmentAlertPolicy::updateOrCreate(['environment' => $environment], $validated);
        AlertPolicy::clearCache();

        return redirect()->back()->with('success', "{$environment->value} alerts updated.");
    }

    /**
     * Save which Telegram channel types of alert go to, or that they are off.
     */
    public function updateTelegramAlertRoutes(TelegramAlertRoutesRequest $request, TelegramAlertRouter $router): RedirectResponse
    {
        $router->save($request->choices());

        return redirect()->back()->with('success', 'Telegram channels updated.');
    }

    /**
     * Save when the Ops Board TV shows its clock (after so many quiet minutes;
     * blank: never) and which page that is (blank: the default clock).
     */
    public function updateOpsBoardIdleClock(Request $request): RedirectResponse
    {
        Gate::authorize('update-system-settings');

        $validated = $request->validate([
            'ops_board_idle_minutes' => ['nullable', 'integer', 'min:1', 'max:'.self::OPS_BOARD_IDLE_MAX_MINUTES],
            'ops_board_idle_url' => ['nullable', 'url:https', 'max:255'],
        ]);

        $url = filled($validated['ops_board_idle_url'] ?? null) ? $validated['ops_board_idle_url'] : null;

        $success = ConfigService::set('ops_board_idle_minutes', $validated['ops_board_idle_minutes'] ?? null)
            && ConfigService::set('ops_board_idle_url', $url);

        if (! $success) {
            return redirect()->back()->withErrors(['ops_board_idle_minutes' => 'Failed to update the Ops Board clock.']);
        }

        return redirect()->back()->with('success', 'Ops Board clock updated.');
    }

    /**
     * Save where Resolv lives and the integration key WatchTowerX calls it with.
     * A blank key keeps the saved one, so the form never has to show it.
     */
    public function updateResolvConnection(Request $request): RedirectResponse
    {
        Gate::authorize('update-system-settings');

        $validated = $request->validate([
            'resolv_base_url' => ['nullable', 'url:http,https', 'max:255'],
            'resolv_api_key' => ['nullable', 'string', 'max:255'],
            'clear_resolv_api_key' => ['boolean'],
        ]);

        $baseUrl = filled($validated['resolv_base_url'] ?? null)
            ? rtrim($validated['resolv_base_url'], '/')
            : null;

        $success = ConfigService::set('resolv_base_url', $baseUrl);

        if ($request->boolean('clear_resolv_api_key')) {
            $success = $success && ConfigService::set('resolv_api_key', null);
        } elseif (filled($validated['resolv_api_key'] ?? null)) {
            $success = $success && ConfigService::set('resolv_api_key', trim($validated['resolv_api_key']));
        }

        if (! $success) {
            return redirect()->back()->withErrors(['resolv_base_url' => 'Failed to update the Resolv connection.']);
        }

        return redirect()->back()->with('success', 'Resolv connection updated.');
    }

    /**
     * Save the GitHub App WatchTowerX reads the organisation through. The private
     * key arrives as the .pem file GitHub gave; a save without one keeps the saved key.
     */
    public function updateGitHubConnection(Request $request): RedirectResponse
    {
        Gate::authorize('update-system-settings');

        $validated = $request->validate([
            'github_organisation' => ['nullable', 'string', 'regex:'.self::GITHUB_ORGANISATION_PATTERN],
            'github_app_id' => ['nullable', 'integer', 'min:1'],
            'github_installation_id' => ['nullable', 'integer', 'min:1'],
            'github_private_key' => ['nullable', 'file', 'max:'.self::GITHUB_PRIVATE_KEY_MAX_KB, function (string $attribute, mixed $file, Closure $fail): void {
                if (openssl_pkey_get_private((string) file_get_contents($file->getRealPath())) === false) {
                    $fail('That file is not a private key. Upload the .pem file GitHub gave you for the app.');
                }
            }],
            'clear_github_private_key' => ['boolean'],
        ], [
            'github_organisation.regex' => 'Enter the organisation name as it appears in its GitHub URL.',
        ]);

        $success = ConfigService::set('github_organisation', $validated['github_organisation'] ?? null)
            && ConfigService::set('github_app_id', $validated['github_app_id'] ?? null)
            && ConfigService::set('github_installation_id', $validated['github_installation_id'] ?? null);

        if ($request->boolean('clear_github_private_key')) {
            $success = $success
                && ConfigService::set('github_private_key', null)
                && ConfigService::set('github_private_key_uploaded_at', null);
        } elseif ($request->hasFile('github_private_key')) {
            $success = $success
                && ConfigService::set('github_private_key', trim((string) $request->file('github_private_key')->get()))
                && ConfigService::set('github_private_key_uploaded_at', now());
        }

        if (! $success) {
            return redirect()->back()->withErrors(['github_organisation' => 'Failed to update the GitHub connection.']);
        }

        return redirect()->back()->with('success', 'GitHub connection updated.');
    }

    /**
     * Ask GitHub, with the saved app details, how many repositories the
     * installation can see, what it may read, and how many requests are left
     * this hour. The permissions are saved, so Settings keeps listing them.
     */
    public function testGitHubConnection(GitHubClient $github): JsonResponse
    {
        Gate::authorize('update-system-settings');

        $response = $github->testConnection();

        if (! $response->ok) {
            return response()->json(['ok' => false, 'message' => $response->error], 422);
        }

        $permissions = $github->permissions();
        $permissions = is_array($permissions) ? $permissions : null;

        if ($permissions !== null) {
            ConfigService::set('github_permissions', $permissions);
        }

        return response()->json([
            'ok' => true,
            'repositories' => (int) ($response->body['total_count'] ?? 0),
            'permissions' => $permissions,
            'rate_limit' => $github->rateLimit(),
        ]);
    }

    /**
     * Generic route handler for future settings
     * Usage: Route::patch('/settings/toggle/{field}', [SettingsController::class, 'toggleGeneric']);
     */
    public function toggleGeneric(string $field): RedirectResponse
    {
        Gate::authorize('update-system-settings');

        // Get metadata to find the setting title
        $metadata = ConfigService::getMetadata();

        if (! array_key_exists($field, $metadata)) {
            return redirect()->back()->withErrors(['error' => 'Invalid setting field.']);
        }

        return $this->toggleSetting($field, $metadata[$field]['title']);
    }

    /**
     * Update user's theme preference
     */
    public function updateTheme(Request $request): RedirectResponse
    {
        // Theme updates are allowed for all authenticated users (self-service)
        $validated = $request->validate([
            'theme' => 'required|string|in:'.implode(',', ThemeService::getAllowedThemes()),
        ]);

        $user = $request->user();
        $success = ThemeService::setUserTheme($user, $validated['theme']);

        if (! $success) {
            return redirect()->back()->withErrors(['theme' => 'Invalid theme selected.']);
        }

        return redirect()->back()->with('success', 'Theme updated successfully.');
    }
}
