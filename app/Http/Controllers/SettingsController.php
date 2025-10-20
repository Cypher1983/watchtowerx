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
     * Toggle email notifications setting
     */
    public function toggleEmail()
    {
        $config = Config::getInstance();
        $config->update([
            'send_monitored_site_email' => !$config->send_monitored_site_email,
        ]);

        return redirect()->back()->with('status', 'Email notification setting updated.');
    }

    /**
     * Toggle telegram notifications setting
     */
    public function toggleNotifications()
    {
        $config = Config::getInstance();
        $config->update([
            'send_monitored_site_notifications' => !$config->send_monitored_site_notifications,
        ]);

        return redirect()->back()->with('status', 'Telegram notification setting updated.');
    }
}
