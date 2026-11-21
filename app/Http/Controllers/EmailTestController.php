<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Mail\ResourceThresholdAlert;
use App\Mail\SiteDownAlert;
use App\Mail\SiteUpAlert;
use App\Mail\WelcomeEmail;
use App\Models\MonitoredSystem;
use App\Models\TelegramConfig;
use App\Models\User;
use App\Services\TelegramService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Inertia\Inertia;
use Inertia\Response;

class EmailTestController extends Controller
{
    public function index(): Response
    {
        $this->checkPermission();

        $systems = MonitoredSystem::select('id', 'name', 'url')
            ->orderBy('name')
            ->get();

        $telegramConfigs = TelegramConfig::select('id', 'name', 'chat_id', 'description', 'is_active')
            ->orderBy('name')
            ->get();

        $mailer = config('mail.default');

        return Inertia::render('Settings/EmailTest', [
            'systems'         => $systems,
            'telegramConfigs' => $telegramConfigs,
            'mailer'          => $mailer,
            'mailerHost'      => config("mail.mailers.{$mailer}.host", 'n/a'),
        ]);
    }

    public function send(Request $request): RedirectResponse
    {
        $this->checkPermission();

        $type = $request->validate(['type' => 'required|in:site-down,site-up,welcome,resource-threshold'])['type'];

        match ($type) {
            'site-down'          => $this->sendSiteDown($request),
            'site-up'            => $this->sendSiteUp($request),
            'welcome'            => $this->sendWelcome($request),
            'resource-threshold' => $this->sendResourceThreshold($request),
        };

        return back()->with('success', 'Test email sent successfully.');
    }

    public function sendTelegram(Request $request): RedirectResponse
    {
        $this->checkPermission();

        $validated = $request->validate([
            'config_name'    => 'required|string|exists:telegram_configs,name',
            'message_type'   => 'required|in:site-down,site-up,resource-threshold,custom',
            'custom_message' => 'required_if:message_type,custom|nullable|string|max:2000',
        ]);

        $telegram = app(TelegramService::class);
        $e        = fn($t) => $telegram->escapeMarkdownV2((string) $t);
        $now      = $e(now()->format('Y-m-d H:i:s T'));

        $message = match ($validated['message_type']) {
            'site-down' =>
                ">──────────────────────\n>🚨 *Site Down Alert*\n>──────────────────────\n\n" .
                "*Site*: {$e('Production API')}\n" .
                "*URL*: {$e('https://api.example.com')}\n" .
                "*Consecutive Failures*: 5\n" .
                "*Reported At*: {$now}\n\n" .
                ">*Last Error*: {$e('Connection refused')}\n" .
                ">*Error Type*: {$e('TIMEOUT')}\n" .
                ">*Error Code*: {$e('504')}\n" .
                ">*Error Time*: {$now}",

            'site-up' =>
                ">──────────────────────\n>✅ *Site Recovery Alert*\n>──────────────────────\n\n" .
                "*Site*: {$e('Production API')}\n" .
                "*URL*: {$e('https://api.example.com')}\n" .
                "*Was Down For*: 47 minutes\n" .
                "*Avg Response Time*: 206ms\n" .
                "*Reported At*: {$now}",

            'resource-threshold' =>
                ">──────────────────────\n>⚠️ *Resource Usage Alert*\n>──────────────────────\n\n" .
                "*Server*: {$e('Web Server 01')}\n" .
                "*Threshold Crossings:*\n" .
                "• CPU: {$e('91.4')}% \\(threshold: 90%\\)\n" .
                "• RAM: {$e('77.2')}% \\(threshold: 75%\\)\n" .
                "*Reported At*: {$now}",

            'custom' => $validated['custom_message'],
        };

        $result = $telegram->sendMessageByConfig($validated['config_name'], $message);

        if ($result['success']) {
            return back()->with('telegram_success', "Message sent via '{$validated['config_name']}'.");
        }

        return back()->with('telegram_error', $result['error'] ?? 'Telegram API returned an error.');
    }

    private function sendSiteDown(Request $request): void
    {
        $request->validate(['to' => 'required|email']);

        $site = new MonitoredSystem([
            'name'                 => 'Production API',
            'url'                  => 'https://api.example.com',
            'status'               => 'down',
            'consecutive_failures' => 5,
            'last_checked_at'      => now()->subMinutes(3),
            'last_downtime_at'     => now()->subMinutes(12),
            'is_online'            => false,
        ]);

        Mail::to($request->to)->send(new SiteDownAlert($site));
    }

    private function sendSiteUp(Request $request): void
    {
        $request->validate(['to' => 'required|email']);

        $site = new MonitoredSystem([
            'name'             => 'Production API',
            'url'              => 'https://api.example.com',
            'status'           => 'up',
            'last_checked_at'  => now(),
            'last_downtime_at' => now()->subMinutes(47),
            'is_online'        => true,
            'response_times'   => [210, 195, 230, 205, 188],
        ]);

        Mail::to($request->to)->send(new SiteUpAlert($site));
    }

    private function sendWelcome(Request $request): void
    {
        $request->validate(['to' => 'required|email']);

        $user = new User(['name' => 'Test User', 'email' => $request->to]);
        $user->created_at = now();

        Mail::to($request->to)->send(new WelcomeEmail($user, 'Temp@Pass123!'));
    }

    private function sendResourceThreshold(Request $request): void
    {
        $request->validate([
            'to'                            => 'required|email',
            'servers'                       => 'required|array|min:1',
            'servers.*.system_id'           => 'required|integer|exists:monitored_systems,id',
            'servers.*.metrics'             => 'required|array|min:1',
            'servers.*.metrics.*.label'     => 'required|string',
            'servers.*.metrics.*.value'     => 'required|numeric|min:0|max:100',
            'servers.*.metrics.*.threshold' => 'required|integer|in:50,75,90',
        ]);

        $systemModels = MonitoredSystem::whereIn('id', collect($request->servers)->pluck('system_id'))
            ->get()
            ->keyBy('id');

        $servers = collect($request->servers)
            ->map(fn($entry) => [
                'server'   => $systemModels[$entry['system_id']],
                'crossings' => $entry['metrics'],
            ])
            ->filter(fn($entry) => $entry['server'] !== null)
            ->values()
            ->all();

        Mail::to($request->to)->send(new ResourceThresholdAlert($servers));
    }

    private function checkPermission(): void
    {
        Gate::authorize('update-system-settings');
    }
}
