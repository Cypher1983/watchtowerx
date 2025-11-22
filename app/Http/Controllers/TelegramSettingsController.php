<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Services\SystemServices\TelegramConfigService;
use App\Models\TelegramConfig;

class TelegramSettingsController extends Controller
{
    /**
     * Display the telegram settings page.
     */
    public function index()
    {
        // Check if user can view system settings
        if (!auth()->user()->hasPermissionTo('view system settings')) {
            abort(403);
        }

        return Inertia::render('Settings/Telegram/Index', [
            'status' => session('status'),
        ]);
    }

    /**
     * Display a listing of telegram configurations.
     */
    public function configsIndex()
    {
        if (!auth()->user()->hasPermissionTo('view system settings')) {
            abort(403);
        }

        $configs = TelegramConfigService::getForFrontend();

        return Inertia::render('Settings/Telegram/Index', [
            'telegramConfigs' => $configs,
            'status' => session('status'),
        ]);
    }

    /**
     * Show the form for creating a new telegram configuration.
     */
    public function configsCreate()
    {
        if (!auth()->user()->hasPermissionTo('update system settings')) {
            abort(403);
        }

        return Inertia::render('Settings/Telegram/Create', [
            'status' => session('status'),
        ]);
    }

    /**
     * Store a newly created telegram configuration.
     */
    public function configsStore(Request $request)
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

        TelegramConfigService::create($validated);

        return redirect()->route('settings.telegram-configs.index')
            ->with('status', 'Telegram configuration created successfully');
    }

    /**
     * Display the specified telegram configuration.
     */
    public function configsShow($telegramConfig)
    {
        if (!auth()->user()->hasPermissionTo('view system settings')) {
            abort(403);
        }

        // Handle route model binding manually if needed
        if (is_string($telegramConfig)) {
            $telegramConfig = TelegramConfig::where('name', $telegramConfig)->firstOrFail();
        }

        return Inertia::render('Settings/Telegram/Show', [
            'telegramConfig' => [
                'name' => $telegramConfig->name,
                'chat_id' => $telegramConfig->chat_id,
                'description' => $telegramConfig->description,
                'is_active' => $telegramConfig->is_active,
                'bot_token_masked' => '••••••••••••••••',
                'created_at' => $telegramConfig->created_at,
                'updated_at' => $telegramConfig->updated_at,
            ],
            'status' => session('status'),
        ]);
    }

    /**
     * Show the form for editing the specified telegram configuration.
     */
    public function configsEdit($telegramConfig)
    {
        if (!auth()->user()->hasPermissionTo('update system settings')) {
            abort(403);
        }

        // Handle route model binding manually if needed
        if (is_string($telegramConfig)) {
            $telegramConfig = TelegramConfig::where('name', $telegramConfig)->firstOrFail();
        }

        return Inertia::render('Settings/Telegram/Edit', [
            'telegramConfig' => [
                'name' => $telegramConfig->name,
                'chat_id' => $telegramConfig->chat_id,
                'description' => $telegramConfig->description,
                'is_active' => $telegramConfig->is_active,
                'bot_token_masked' => '••••••••••••••••',
            ],
            'status' => session('status'),
        ]);
    }

    /**
     * Update the specified telegram configuration.
     */
    public function configsUpdate(Request $request, $telegramConfig)
    {
        if (!auth()->user()->hasPermissionTo('update system settings')) {
            abort(403);
        }

        // Handle route model binding manually if needed
        if (is_string($telegramConfig)) {
            $telegramConfig = TelegramConfig::where('name', $telegramConfig)->firstOrFail();
        }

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
            ->with('status', 'Telegram configuration updated successfully');
    }

    /**
     * Remove the specified telegram configuration.
     */
    public function configsDestroy($telegramConfig)
    {
        if (!auth()->user()->hasPermissionTo('update system settings')) {
            abort(403);
        }

        // Handle route model binding manually if needed
        if (is_string($telegramConfig)) {
            $telegramConfig = TelegramConfig::where('name', $telegramConfig)->firstOrFail();
        }

        $success = TelegramConfigService::delete($telegramConfig->name);

        if (!$success) {
            return redirect()->back()->withErrors(['error' => 'Failed to delete Telegram configuration']);
        }

        return redirect()->route('settings.telegram-configs.index')
            ->with('status', 'Telegram configuration deleted successfully');
    }

    /**
     * Get all Telegram configurations for frontend
     */
    public function getConfigs()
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
    public function updateConfig(Request $request)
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
    public function toggleConfig(Request $request)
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
    public function createConfig(Request $request)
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
    public function deleteConfig(Request $request)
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