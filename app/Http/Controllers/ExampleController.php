<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Services\ConfigService;

/**
 * Example controller showing how to use globally accessible configs
 */
class ExampleController extends Controller
{
    /**
     * Example using the ConfigService directly
     */
    public function exampleWithService()
    {
        // Get all configs
        $allConfigs = ConfigService::all();
        
        // Get a specific config
        $emailEnabled = ConfigService::get('send_monitored_site_email', false);
        
        // Check if notifications are enabled
        $notificationsEnabled = ConfigService::get('send_monitored_site_notifications', false);
        
        // Configs are also globally available in Inertia through middleware
        return Inertia::render('Example/Index', [
            'localConfigs' => $allConfigs, // This would be redundant since configs are global
            'emailEnabled' => $emailEnabled,
        ]);
    }
    
    /**
     * Example using helper functions
     */
    public function exampleWithHelpers()
    {
        // Get all configs using helper
        $allConfigs = app_config();
        
        // Get specific config using helper
        $emailEnabled = app_config('send_monitored_site_email', false);
        
        // Check if feature is enabled using helper
        $telegramEnabled = is_feature_enabled('send_monitored_site_notifications');
        
        // Example: Conditional logic based on config
        if ($emailEnabled) {
            // Do something when email notifications are enabled
        }
        
        return Inertia::render('Example/Index', [
            'message' => 'Configs are available globally!',
        ]);
    }
    
    /**
     * Example of updating configs programmatically
     */
    public function updateConfigExample()
    {
        // Update a config using service
        $success = ConfigService::set('send_monitored_site_email', true);
        
        // Or toggle a config
        $toggled = ConfigService::toggle('send_monitored_site_notifications');
        
        // Or using helper
        $helperToggle = toggle_app_config('send_monitored_site_email');
        
        return redirect()->back()->with('status', 'Config updated programmatically!');
    }
}