<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Models\AlertContact;
use App\Models\MonitoredSystem;
use App\Services\SystemServices\ConfigService;
use App\Services\SystemServices\TelegramConfigService;
use App\Services\SystemServices\ThemeService;
use App\Models\ScheduledTask;

class SettingsController extends Controller
{
    /**
     * Display the main settings page.
     */
    public function index()
    {
        // Check if user can view system settings
        if (!auth()->user()->hasPermissionTo('view system settings')) {
            abort(403);
        }

        $tab    = request()->query('tab', 'general');
        $mailer = config('mail.default');

        return Inertia::render('Settings/Hub', [
            'status'         => session('status'),
            'flashSuccess'   => session('success'),
            'flashTgSuccess' => session('telegram_success'),
            'flashTgError'   => session('telegram_error'),
            'initialTab'     => $tab,
            'contacts'        => AlertContact::with('monitoredSystems:id,name')->orderBy('name')->get(),
            'systems'         => MonitoredSystem::select('id', 'name', 'url')->orderBy('name')->get(),
            'mailer'          => $mailer,
            'mailerHost'      => config("mail.mailers.{$mailer}.host", 'n/a'),
            'telegramConfigs' => TelegramConfigService::getForFrontend(),
            'tasks'           => ScheduledTask::withTrashed()->orderBy('task_name')->get(),
            'taskOutput'      => session('task_output'),
            'taskSuccess'     => session('task_success'),
            'taskName'        => session('task_name'),
        ]);
    }

    /**
     * Generic method to toggle any boolean setting
     */
    private function toggleSetting(string $field, string $settingName)
    {
        $success = ConfigService::toggle($field);

        if (!$success) {
            return redirect()->back()->withErrors(['error' => 'Invalid setting field.']);
        }

        return redirect()->back()->with('status', $settingName . ' setting updated.');
    }

    /**
     * Toggle email notifications setting
     */
    public function toggleEmail()
    {
        if (!auth()->user()->hasPermissionTo('update system settings')) {
            abort(403);
        }

        return $this->toggleSetting('send_monitored_site_email', 'Email notification');
    }

    /**
     * Toggle telegram notifications setting
     */
    public function toggleNotifications()
    {
        if (!auth()->user()->hasPermissionTo('update system settings')) {
            abort(403);
        }

        return $this->toggleSetting('send_monitored_site_notifications', 'Telegram notification');
    }

    /**
     * Update URL monitor timeout setting.
     */
    public function updateUrlMonitorTimeout(Request $request)
    {
        if (!auth()->user()->hasPermissionTo('update system settings')) {
            abort(403);
        }

        $validated = $request->validate([
            'url_monitor_timeout_seconds' => 'required|integer|min:1|max:120',
        ]);

        $success = ConfigService::set('url_monitor_timeout_seconds', (int) $validated['url_monitor_timeout_seconds']);

        if (!$success) {
            return redirect()->back()->withErrors(['url_monitor_timeout_seconds' => 'Failed to update URL monitor timeout.']);
        }

        return redirect()->back()->with('status', 'URL monitor timeout updated.');
    }

    /**
     * Update global resource alert thresholds.
     */
    public function updateResourceAlertThresholds(Request $request)
    {
        if (!auth()->user()->hasPermissionTo('update system settings')) {
            abort(403);
        }

        $validated = $request->validate([
            'resource_alert_thresholds'   => 'required|array|min:1|max:10',
            'resource_alert_thresholds.*' => 'integer|min:1|max:99',
        ]);

        $thresholds = array_values(array_unique($validated['resource_alert_thresholds']));
        sort($thresholds);

        $success = ConfigService::set('resource_alert_thresholds', $thresholds);

        if (!$success) {
            return redirect()->back()->withErrors(['resource_alert_thresholds' => 'Failed to update thresholds.']);
        }

        return redirect()->back()->with('status', 'Resource alert thresholds updated.');
    }

    /**
     * Update global beacon silence threshold.
     */
    public function updateBeaconSilenceThreshold(Request $request)
    {
        if (!auth()->user()->hasPermissionTo('update system settings')) {
            abort(403);
        }

        $validated = $request->validate([
            'beacon_silence_threshold_minutes' => 'required|integer|min:1|max:60',
        ]);

        $success = ConfigService::set('beacon_silence_threshold_minutes', (int) $validated['beacon_silence_threshold_minutes']);

        if (!$success) {
            return redirect()->back()->withErrors(['beacon_silence_threshold_minutes' => 'Failed to update beacon silence threshold.']);
        }

        return redirect()->back()->with('status', 'Beacon silence threshold updated.');
    }

    /**
     * Toggle telegram disabled setting
     */
    public function toggleTelegramDisabled()
    {
        if (!auth()->user()->hasPermissionTo('update system settings')) {
            abort(403);
        }

        return $this->toggleSetting('telegram_disabled', 'Telegram disabled');
    }

    /**
     * Generic route handler for future settings
     * Usage: Route::patch('/settings/toggle/{field}', [SettingsController::class, 'toggleGeneric']);
     */
    public function toggleGeneric(string $field)
    {
        if (!auth()->user()->hasPermissionTo('update system settings')) {
            abort(403);
        }

        // Get metadata to find the setting title
        $metadata = ConfigService::getMetadata();

        if (!array_key_exists($field, $metadata)) {
            return redirect()->back()->withErrors(['error' => 'Invalid setting field.']);
        }

        return $this->toggleSetting($field, $metadata[$field]['title']);
    }

    /**
     * Bulk update multiple settings
     */
    public function bulkUpdate(Request $request)
    {
        if (!auth()->user()->hasPermissionTo('update system settings')) {
            abort(403);
        }

        $updates = $request->validate([
            'settings' => 'required|array',
            'settings.*' => 'boolean',
        ]);

        $errors = [];
        $successCount = 0;

        foreach ($updates['settings'] as $field => $value) {
            if (ConfigService::set($field, $value)) {
                $successCount++;
            } else {
                $errors[] = "Failed to update {$field}";
            }
        }

        if (!empty($errors)) {
            return redirect()->back()->withErrors($errors);
        }

        return redirect()->back()->with('status', "{$successCount} setting(s) updated successfully.");
    }

    /**
     * Reset all settings to defaults
     */
    public function resetToDefaults()
    {
        if (!auth()->user()->hasPermissionTo('update system settings')) {
            abort(403);
        }

        // Define default values (these should match your Config model defaults)
        $defaults = [
            'send_monitored_site_email' => true,
            'send_monitored_site_notifications' => true,
            'telegram_disabled' => false,
            'url_monitor_timeout_seconds' => 15,
        ];

        $successCount = 0;
        foreach ($defaults as $field => $value) {
            if (ConfigService::set($field, $value)) {
                $successCount++;
            }
        }

        return redirect()->back()->with('status', "Settings reset to defaults ({$successCount} updated).");
    }

    /**
     * Update user's theme preference
     */
    public function updateTheme(Request $request)
    {
        // Theme updates are allowed for all authenticated users (self-service)
        $validated = $request->validate([
            'theme' => 'required|string|in:' . implode(',', ThemeService::getAllowedThemes()),
        ]);

        $user = $request->user();
        $success = ThemeService::setUserTheme($user, $validated['theme']);

        if (!$success) {
            return redirect()->back()->withErrors(['theme' => 'Invalid theme selected.']);
        }

        return redirect()->back()->with('status', 'Theme updated successfully.');
    }
}
