<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Services\SystemServices\ConfigService;
use App\Services\SystemServices\ThemeService;
use App\Services\SystemServices\TelegramConfigService;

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

        return Inertia::render('Settings/Index', [
            'status' => session('status'),
        ]);
    }

    /**
     * Display the telegram settings page.
     */
    public function telegram()
    {
        // Check if user can view system settings
        if (!auth()->user()->hasPermissionTo('view system settings')) {
            abort(403);
        }

        return Inertia::render('Settings/Telegram', [
            'status' => session('status'),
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
     * Generic route handler for future settings
     * Usage: Route::patch('/settings/toggle/{field}', [SettingsController::class, 'toggleGeneric']);
     */
    public function toggleGeneric(Request $request, string $field)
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

    /**
     * Get all Telegram configurations for frontend
     */
    public function getTelegramConfigs()
    {
        if (!auth()->user()->hasPermissionTo('view system settings')) {
            abort(403);
        }

        return response()->json([
            'telegramConfigs' => TelegramConfigService::getForFrontend()
        ]);
    }

    /**
     * Update a Telegram configuration
     */
    public function updateTelegramConfig(Request $request)
    {
        if (!auth()->user()->hasPermissionTo('update system settings')) {
            abort(403);
        }

        $validated = $request->validate([
            'name' => 'required|string',
            'bot_token' => 'nullable|string',
            'chat_id' => 'nullable|string',
            'description' => 'nullable|string',
            'is_active' => 'boolean',
        ]);

        $success = TelegramConfigService::update($validated['name'], $validated);

        if (!$success) {
            return response()->json(['error' => 'Failed to update Telegram configuration'], 422);
        }

        return response()->json(['message' => 'Telegram configuration updated successfully']);
    }

    /**
     * Toggle a Telegram configuration active status
     */
    public function toggleTelegramConfig(Request $request)
    {
        if (!auth()->user()->hasPermissionTo('update system settings')) {
            abort(403);
        }

        $validated = $request->validate([
            'name' => 'required|string',
            'is_active' => 'required|boolean',
        ]);

        $success = TelegramConfigService::update($validated['name'], [
            'is_active' => $validated['is_active']
        ]);

        if (!$success) {
            return response()->json(['error' => 'Failed to toggle Telegram configuration'], 422);
        }

        $status = $validated['is_active'] ? 'enabled' : 'disabled';
        return response()->json(['message' => "Telegram configuration '{$validated['name']}' {$status}"]);
    }

    /**
     * Create a new Telegram configuration
     */
    public function createTelegramConfig(Request $request)
    {
        if (!auth()->user()->hasPermissionTo('update system settings')) {
            abort(403);
        }

        $validated = $request->validate([
            'name' => 'required|string|unique:telegram_configs,name',
            'bot_token' => 'required|string',
            'chat_id' => 'required|string',
            'description' => 'nullable|string',
            'is_active' => 'boolean',
        ]);

        $config = TelegramConfigService::create($validated);

        return response()->json([
            'message' => 'Telegram configuration created successfully',
            'config' => $config
        ]);
    }

    /**
     * Delete a Telegram configuration
     */
    public function deleteTelegramConfig(Request $request)
    {
        if (!auth()->user()->hasPermissionTo('update system settings')) {
            abort(403);
        }

        $validated = $request->validate([
            'name' => 'required|string',
        ]);

        $success = TelegramConfigService::delete($validated['name']);

        if (!$success) {
            return response()->json(['error' => 'Failed to delete Telegram configuration'], 422);
        }

        return response()->json(['message' => 'Telegram configuration deleted successfully']);
    }
}
