<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use App\Services\SystemServices\TelegramConfigService;
use App\Models\TelegramConfig;
use Illuminate\Support\Facades\Gate;

class TelegramSettingsController extends Controller
{
    // The old Telegram pages (list, create, view, edit) live on the Settings
    // Telegram tab now. Their URLs keep the same permission checks, then
    // redirect there, so bookmarks work and the 403s still apply.

    public function configsIndex(): RedirectResponse
    {
        Gate::authorize('viewAny', TelegramConfig::class);

        return $this->toTelegramTab();
    }

    public function configsCreate(): RedirectResponse
    {
        Gate::authorize('create', TelegramConfig::class);

        return $this->toTelegramTab();
    }

    /**
     * Store a newly created telegram configuration.
     */
    public function configsStore(Request $request): RedirectResponse
    {
        Gate::authorize('create', TelegramConfig::class);

        $validated = $request->validate([
            'name' => 'required|string|unique:telegram_configs,name',
            'bot_token' => 'required|string',
            'chat_id' => 'required|string',
            'description' => 'nullable|string',
            'is_active' => 'boolean',
        ]);

        TelegramConfigService::create($validated);

        return redirect()->route('settings.telegram-configs.index')
            ->with('success', 'Telegram configuration created successfully');
    }

    public function configsShow($telegramConfig): RedirectResponse
    {
        // Handle route model binding manually if needed
        if (is_string($telegramConfig)) {
            $telegramConfig = TelegramConfig::where('name', $telegramConfig)->firstOrFail();
        }

        Gate::authorize('view', $telegramConfig);

        return $this->toTelegramTab();
    }

    public function configsEdit($telegramConfig): RedirectResponse
    {
        // Handle route model binding manually if needed
        if (is_string($telegramConfig)) {
            $telegramConfig = TelegramConfig::where('name', $telegramConfig)->firstOrFail();
        }

        Gate::authorize('update', $telegramConfig);

        return $this->toTelegramTab();
    }

    private function toTelegramTab(): RedirectResponse
    {
        return redirect()->route('settings.index', ['tab' => 'telegram']);
    }

    /**
     * Update the specified telegram configuration.
     */
    public function configsUpdate(Request $request, $telegramConfig): RedirectResponse
    {
        // Handle route model binding manually if needed
        if (is_string($telegramConfig)) {
            $telegramConfig = TelegramConfig::where('name', $telegramConfig)->firstOrFail();
        }

        Gate::authorize('update', $telegramConfig);

        $validated = $request->validate([
            'bot_token' => 'required|string',
            'chat_id' => 'required|string',
            'description' => 'nullable|string',
            'is_active' => 'boolean',
        ]);

        $success = TelegramConfigService::update($telegramConfig->name, $validated);

        if (!$success) {
            return redirect()->back()->withErrors(['error' => 'Failed to update Telegram configuration']);
        }

        return redirect()->route('settings.telegram-configs.index')
            ->with('success', 'Telegram configuration updated successfully');
    }

    /**
     * Remove the specified telegram configuration.
     */
    public function configsDestroy($telegramConfig): RedirectResponse
    {
        // Handle route model binding manually if needed
        if (is_string($telegramConfig)) {
            $telegramConfig = TelegramConfig::where('name', $telegramConfig)->firstOrFail();
        }

        Gate::authorize('delete', $telegramConfig);

        $success = TelegramConfigService::delete($telegramConfig->name);

        if (!$success) {
            return redirect()->back()->withErrors(['error' => 'Failed to delete Telegram configuration']);
        }

        return redirect()->route('settings.telegram-configs.index')
            ->with('success', 'Telegram configuration deleted successfully');
    }

    /**
     * Get all Telegram configurations for frontend
     */
    public function getConfigs(): JsonResponse
    {
        Gate::authorize('viewAny', TelegramConfig::class);

        return response()->json([
            'telegramConfigs' => TelegramConfigService::getForFrontend()
        ]);
    }

    /**
     * Update a Telegram configuration
     */
    public function updateConfig(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string',
            'bot_token' => 'nullable|string',
            'chat_id' => 'nullable|string',
            'description' => 'nullable|string',
            'is_active' => 'boolean',
        ]);

        // The policy authorizes a specific config; checking the class threw for non-admins.
        $telegramConfig = TelegramConfig::where('name', $validated['name'])->firstOrFail();
        Gate::authorize('update', $telegramConfig);

        $success = TelegramConfigService::update($validated['name'], $validated);

        if (!$success) {
            return response()->json(['error' => 'Failed to update Telegram configuration'], 422);
        }

        return response()->json(['message' => 'Telegram configuration updated successfully']);
    }

    /**
     * Toggle a Telegram configuration active status
     */
    public function toggleConfig(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string',
            'is_active' => 'required|boolean',
        ]);

        $telegramConfig = TelegramConfig::where('name', $validated['name'])->firstOrFail();
        Gate::authorize('toggleActive', $telegramConfig);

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
    public function createConfig(Request $request): JsonResponse
    {
        Gate::authorize('create', TelegramConfig::class);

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
    public function deleteConfig(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string',
        ]);

        $telegramConfig = TelegramConfig::where('name', $validated['name'])->firstOrFail();
        Gate::authorize('delete', $telegramConfig);

        $success = TelegramConfigService::delete($validated['name']);

        if (!$success) {
            return response()->json(['error' => 'Failed to delete Telegram configuration'], 422);
        }

        return response()->json(['message' => 'Telegram configuration deleted successfully']);
    }
}
