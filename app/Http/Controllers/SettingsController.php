<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Models\Config;

class SettingsController extends Controller
{
    /**
     * Display the settings page.
     */
    public function index()
    {
        $config = Config::getInstance();
        
        return Inertia::render('Settings/Index', [
            'status' => session('status'),
            'config' => [
                'send_monitored_site_email' => $config->send_monitored_site_email,
                'send_monitored_site_notifications' => $config->send_monitored_site_notifications,
            ],
        ]);
    }

    /**
     * Generic method to toggle any boolean setting
     */
    private function toggleSetting(string $field, string $settingName)
    {
        $config = Config::getInstance();
        
        // Validate that the field exists in the fillable array
        if (!in_array($field, $config->getFillable())) {
            return redirect()->back()->withErrors(['error' => 'Invalid setting field.']);
        }
        
        $config->update([
            $field => !$config->$field,
        ]);

        return redirect()->back()->with('status', $settingName . ' setting updated.');
    }

    /**
     * Toggle email notifications setting
     */
    public function toggleEmail()
    {
        return $this->toggleSetting('send_monitored_site_email', 'Email notification');
    }

    /**
     * Toggle telegram notifications setting
     */
    public function toggleNotifications()
    {
        return $this->toggleSetting('send_monitored_site_notifications', 'Telegram notification');
    }

    /**
     * Generic route handler for future settings
     * Usage: Route::patch('/settings/toggle/{field}', [SettingsController::class, 'toggleGeneric']);
     */
    public function toggleGeneric(Request $request, string $field)
    {
        // Define allowed fields and their display names
        $allowedFields = [
            'send_monitored_site_email' => 'Email notification',
            'send_monitored_site_notifications' => 'Telegram notification',
            // Future fields can be added here:
            // 'send_sms_notifications' => 'SMS notification',
            // 'enable_maintenance_mode' => 'Maintenance mode',
        ];

        if (!array_key_exists($field, $allowedFields)) {
            return redirect()->back()->withErrors(['error' => 'Invalid setting field.']);
        }

        return $this->toggleSetting($field, $allowedFields[$field]);
    }
}
