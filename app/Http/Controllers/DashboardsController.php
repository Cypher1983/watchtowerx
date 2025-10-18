<?php

namespace App\Http\Controllers;

use Illuminate\View\View;
use App\Models\Alert;
use App\Models\UptimeLog;
use Illuminate\Http\Request;
use App\Models\EmailProcessing;
use App\Models\MonitoredSystem;
use App\Models\TelegramActivity;
use Illuminate\Support\Facades\DB;
use App\Models\Error;
use Carbon\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class DashboardsController extends Controller
{

    public function recentalerts(): Response
    {
        $alerts = Alert::latest()->take(20)->get();
        return Inertia::render('RecentAlerts', [
            'alerts' => $alerts
        ]);
    }

    public function telegramactivity(): Response
    {
        $telegram = TelegramActivity::orderBy('sent_at', 'desc')->take(20)->get()->map(function ($t) {
            $t->time = $t->sent_at->diffForHumans();
            return $t;
        });
        return Inertia::render('TelegramActivity', [
            'telegram' => $telegram
        ]);
    }

    public function index(): Response
    {
        $systems = MonitoredSystem::where('is_active', 1)->get()->map(function ($t) {
            $t->last_checked = Carbon::parse($t->last_checked_at)->format('d M Y H:i');
            return $t;
        });
        $uptimeData = UptimeLog::orderBy('log_date')->get();
        $emailData = EmailProcessing::orderBy('process_date')->get();
        $alerts = Alert::latest()->take(5)->get();
        $telegram = TelegramActivity::orderBy('sent_at', 'desc')->take(5)->get()->map(function ($t) {
            $t->time = $t->sent_at->diffForHumans();
            return $t;
        });
        $errorData = Error::orderby('occurred_at')->get();

        $summary = [
            'total_systems' => $systems->count(),
            'total_alerts' => $alerts->count(),
            'total_emails' => $emailData->sum('emails_processed'),
            'average_uptime' => $uptimeData->avg('uptime_percent'),
        ];
        
        return Inertia::render('Dashboard', [
            'systems' => $systems,
            'uptimeData' => $uptimeData,
            'emailData' => $emailData,
            'alerts' => $alerts,
            'telegram' => $telegram,
            'summary' => $summary,
            'errorData' => $errorData
        ]);
    }

}
