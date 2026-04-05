<?php

namespace App\Services\MonitoredSystemServices;

use App\Models\MonitoredSystem;
use App\Mail\SiteDownAlert;
use App\Mail\SiteUpAlert;
use App\Services\TelegramService;
use App\Services\SystemServices\TimezoneService;
use App\Models\MonitoredSystemStatusLog;
use App\Models\Error;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;

class UrlMonitorService
{
    protected int $timeoutSeconds = 15;
    protected array $validStatusCodes = [200, 201, 202, 204, 301, 302, 304, 307, 308];
    protected int $failureThreshold = 2;
    protected int $maxAttempts = 3;
    protected array $retryDelaySeconds = [1, 2];
    private const UPTIME_BASELINE_MIN_CHECKS = 12;
    private const UPTIME_BASELINE_MIN_SECONDS = 86400;

    public function __construct(
        protected string $alertEmail = 'rasupport@consulteaze.com',
        protected TelegramService $telegramService = new TelegramService()
    ) {
        // Load timeout from DB-backed app config with safe fallback.
        try {
            $configuredTimeout = (int) app_config('url_monitor_timeout_seconds', 15);
        } catch (\Throwable $e) {
            $configuredTimeout = 15;
        }

        $this->timeoutSeconds = max(1, $configuredTimeout);
    }

    /**
     * Monitor all active sites with cron monitoring enabled
     */
    public function monitorAllSites(): array
    {
        $results = [];
        MonitoredSystem::where('is_active', 1)
            ->where('type', 'Website')
            ->where('enable_cron_monitoring', 1)
            ->each(function ($site) use (&$results) {
                $results[] = $this->monitorSite($site);
            });
        return $results;
    }

    /**
     * Monitor a specific site
     */
    public function monitorSite(MonitoredSystem $site): array
    {
        try {
            Log::info("Checking system: {$site->name} ({$site->url})");
            $responseTime = null;
            $statusCode = null;
            $newStatus = 'Up';
            $error = null;
            $errorType = null;
            $errorMessage = null;
            $currentFailures = $site->consecutive_failures ?? 0;

            if ($site->type === 'Website') {
                $checkResult = $this->checkWebsiteWithRetry($site);
                $responseTime = $checkResult['response_time'];
                $statusCode = $checkResult['status_code'];
                $newStatus = $checkResult['status'];
                $error = $checkResult['error'];
                $errorType = $checkResult['error_type'];
                $errorMessage = $checkResult['error_message'];

                // Debounce first transient failures to reduce false positives.
                if ($newStatus === 'Down' && $site->is_online && ($currentFailures + 1) < $this->failureThreshold) {
                    $site->consecutive_failures = $currentFailures + 1;
                    $site->last_checked_at = now();
                    $site->notes = $error ?? 'Transient check failure';
                    $site->save();

                    Log::warning("Transient failure for {$site->name}; keeping site online until {$this->failureThreshold} consecutive failures.", [
                        'site_id' => $site->id,
                        'error' => $error,
                        'consecutive_failures' => $site->consecutive_failures,
                    ]);

                    return [
                        'site' => $site->name,
                        'url' => $site->url,
                        'type' => $site->type,
                        'status' => 'Up',
                        'response_time' => $responseTime ? round($responseTime, 2) : null,
                        'status_code' => $statusCode,
                        'uptime_30d' => $site->uptime_30d,
                        'notes' => $site->notes,
                        'warning' => 'Transient failure detected; waiting for confirmation before marking offline.',
                    ];
                }

                // Log this check in monitored_system_status_logs only for stable states.
                MonitoredSystemStatusLog::create([
                    'monitored_system_id' => $site->id,
                    'status' => $newStatus,
                    'checked_at' => now(),
                    'response_time' => $responseTime ? round($responseTime, 2) : null,
                    'status_code' => $statusCode,
                ]);

                // Update status field first
                $site->status = $newStatus;
                $site->notes = $error ?? null;

                // Calculate uptime_30d
                $this->calculateAndUpdateUptime($site);

                // Save all changes including uptime calculation
                $site->save();
            }

            if ($newStatus === 'Up') {
                $this->handleSiteOnline($site, $responseTime ?? 0, $statusCode ?? 200);
                return [
                    'site' => $site->name,
                    'url' => $site->url,
                    'type' => $site->type,
                    'status' => 'Up',
                    'response_time' => $responseTime ? round($responseTime, 2) : null,
                    'status_code' => $statusCode,
                    'uptime_30d' => $site->uptime_30d,
                    'notes' => $site->notes,
                ];
            } else {
                $this->handleSiteOffline($site, $error ?? 'Unknown error');
                return [
                    'site' => $site->name,
                    'url' => $site->url,
                    'type' => $site->type,
                    'status' => 'Down',
                    'error' => $error ?? 'Unknown error',
                    'consecutive_failures' => $site->consecutive_failures,
                    'uptime_30d' => $site->uptime_30d,
                    'notes' => $site->notes,
                ];
            }
        } catch (\Exception $e) {
            $site->status = 'Down';
            $this->calculateAndUpdateUptime($site);
            $site->save();
            $this->handleSiteOffline($site, $e->getMessage());
            return [
                'site' => $site->name,
                'url' => $site->url,
                'type' => $site->type,
                'status' => 'Down',
                'error' => $e->getMessage(),
                'consecutive_failures' => $site->consecutive_failures,
                'uptime_30d' => $site->uptime_30d,
                'notes' => $site->notes,
            ];
        }
    }

    /**
     * Execute a website check with internal retries and exponential backoff.
     */
    protected function checkWebsiteWithRetry(MonitoredSystem $site): array
    {
        $lastFailure = [
            'status' => 'Down',
            'response_time' => null,
            'status_code' => null,
            'error' => 'Unknown error',
            'error_type' => 'UnknownError',
            'error_message' => 'Unknown error',
        ];

        for ($attempt = 1; $attempt <= $this->maxAttempts; $attempt++) {
            $attemptStart = microtime(true);

            try {
                $response = Http::timeout($this->timeoutSeconds)->get($site->url);
                $responseTime = (microtime(true) - $attemptStart) * 1000;
                $statusCode = $response->status();

                if (in_array($statusCode, $this->validStatusCodes, true)) {
                    return [
                        'status' => 'Up',
                        'response_time' => $responseTime,
                        'status_code' => $statusCode,
                        'error' => null,
                        'error_type' => null,
                        'error_message' => null,
                    ];
                }

                $lastFailure = $this->buildHttpFailureResult($statusCode, $responseTime);

                // Retry transient server-side failures only.
                $shouldRetry = $statusCode >= 500;
                if ($shouldRetry && $attempt < $this->maxAttempts) {
                    $this->sleepBeforeRetry($attempt);
                    continue;
                }

                break;
            } catch (ConnectionException $e) {
                $responseTime = (microtime(true) - $attemptStart) * 1000;
                $lastFailure = $this->buildConnectionFailureResult($e->getMessage(), $responseTime);

                if ($attempt < $this->maxAttempts) {
                    $this->sleepBeforeRetry($attempt);
                    continue;
                }
            }
        }

        Error::create([
            'system_id' => $site->id,
            'error_code' => $this->formatErrorCodeForStorage($lastFailure['status_code'], $lastFailure['error_type']),
            'error_type' => $lastFailure['error_type'],
            'error_message' => $lastFailure['error_message'],
            'occurred_at' => now(),
        ]);

        return $lastFailure;
    }

    protected function buildHttpFailureResult(int $statusCode, float $responseTime): array
    {
        if ($statusCode >= 500) {
            $errorType = 'ServerError';
            $errorMessage = "Server Error (HTTP {$statusCode})";
            $error = $errorMessage;
        } elseif ($statusCode >= 400) {
            $errorType = 'ClientError';
            $errorMessage = "Client Error (HTTP {$statusCode})";
            $error = $errorMessage;
        } else {
            $errorType = 'HttpError';
            $errorMessage = "Unexpected HTTP status code: {$statusCode}";
            $error = "HTTP {$statusCode}";
        }

        return [
            'status' => 'Down',
            'response_time' => $responseTime,
            'status_code' => $statusCode,
            'error' => $error,
            'error_type' => $errorType,
            'error_message' => $errorMessage,
        ];
    }

    protected function buildConnectionFailureResult(string $errorMessage, float $responseTime): array
    {
        if (
            strpos($errorMessage, 'Could not resolve host') !== false ||
            strpos($errorMessage, 'getaddrinfo failed') !== false ||
            strpos($errorMessage, 'Name or service not known') !== false
        ) {
            $statusCode = 6;
            $error = 'Could not resolve host';
            $errorType = 'DnsError';
            $normalizedMessage = 'Could not resolve host';
        } elseif (
            strpos($errorMessage, 'Connection timed out') !== false ||
            strpos($errorMessage, 'timeout') !== false
        ) {
            $statusCode = 28;
            $error = 'Connection timeout';
            $errorType = 'TimeoutError';
            $normalizedMessage = 'Connection timed out';
        } elseif (strpos($errorMessage, 'Connection refused') !== false) {
            $statusCode = 7;
            $error = 'Connection refused';
            $errorType = 'ConnectionRefusedError';
            $normalizedMessage = 'Connection refused by server';
        } else {
            $statusCode = 0;
            $error = 'Connection error: ' . $errorMessage;
            $errorType = 'ConnectionError';
            $normalizedMessage = 'Connection error: ' . $errorMessage;
        }

        return [
            'status' => 'Down',
            'response_time' => $responseTime,
            'status_code' => $statusCode,
            'error' => $error,
            'error_type' => $errorType,
            'error_message' => $normalizedMessage,
        ];
    }

    protected function formatErrorCodeForStorage(?int $statusCode, ?string $errorType): int|string
    {
        if (in_array($errorType, ['ServerError', 'ClientError', 'HttpError'], true)) {
            return $statusCode ?? 0;
        }

        if ($statusCode === null) {
            return 'cURL error';
        }

        return $statusCode > 0 ? "cURL error {$statusCode}" : 'cURL error';
    }

    protected function sleepBeforeRetry(int $attempt): void
    {
        $delaySeconds = $this->retryDelaySeconds[$attempt - 1] ?? 0;

        if ($delaySeconds > 0) {
            usleep($delaySeconds * 1000000);
        }
    }

    /**
     * Handle when a site is online
     */
    protected function handleSiteOnline(MonitoredSystem $site, float $responseTime, int $statusCode): void
    {
        $wasOffline = !$site->is_online;


        if ($wasOffline && $site->consecutive_failures >= 2) {
            Log::info("Site back online: {$site->name} ({$site->url})");
            // Send "site back up" email

            $this->sendUpAlert($site, $responseTime, $statusCode);

            // Reset alert tracking since site is back up
            $site->last_alert_sent_at = null;
            $site->save();
        }

        $site->markOnline($responseTime);

        Log::info("Site online: {$site->name} - {$responseTime}ms - HTTP {$statusCode}");
    }

    /**
     * Handle when a site is offline
     */
    protected function handleSiteOffline(MonitoredSystem $site, string $error): void
    {
        $wasOnline = $site->is_online;

        $site->markOffline();
        // try {
        //     MonitoredSystemStatusLog::create([
        //         'monitored_system_id' => $site->id,
        //         'status' => 'Down',
        //         'checked_at' => now(),
        //         'response_time' => null,
        //         'status_code' => null,
        //     ]);
        // } catch (\Exception $e) {
        //     Log::error("Failed to write status log for {$site->name}: {$e->getMessage()}");
        // }

        // // Update consecutive failures and first detected down timestamp
        // $site->consecutive_failures = ($site->consecutive_failures ?? 0) + 1;
        // if (empty($site->last_downtime_at)) {
        //     $site->last_downtime_at = now();
        // }

        // // Calculate uptime_30d after adding the new status log
        // $this->calculateAndUpdateUptime($site);

        // $site->save();
        Log::warning("Site offline: {$site->name} ({$site->url}) - {$error}");

        // Send down alert when threshold/reminder rules are met.
        $this->sendDownAlert($site);
    }

    /**
     * Send down alert email
     */
    protected function sendDownAlert(MonitoredSystem $site): void
    {
        try {
            // Determine if we should send an alert (initial or reminder)
            $shouldSendAlert = false;
            $isReminder = false;

            if ($site->consecutive_failures === $this->failureThreshold) {
                $shouldSendAlert = true;
                $isReminder = false;
            } elseif ($site->last_alert_sent_at && $site->last_alert_sent_at->addMinutes(30)->isPast()) {
                $shouldSendAlert = true;
                $isReminder = true;
            }

            if (!$shouldSendAlert) {
                Log::info("Skipping down alert until failure threshold/reminder window is met for: {$site->name}", [
                    'consecutive_failures' => $site->consecutive_failures,
                ]);
                return;
            }

            // Send email alert only if email notifications are enabled
            if (is_feature_enabled('send_monitored_site_email')) {
                Mail::to($this->alertEmail)
                    ->send(new SiteDownAlert($site));
                Log::info("Down email alert sent for: {$site->name}");
            } else {
                Log::info("Email notifications disabled - skipping email alert for: {$site->name}");
            }

            // Send Telegram notification only if Telegram notifications are enabled
            if (is_feature_enabled('send_monitored_site_notifications')) {
                $lastError = $site->errors()->latest('occurred_at')->first();

                // Compile message for telegram

                if ($isReminder) {
                    $message = "⏰ *Site Still Down Reminder*\n\n" .
                        "*Reminder*: The monitored site \"" . $this->telegramService->escapeMarkdownV2($site->name) . "\" is still offline\\.\n\n";
                } else {
                    $message = "🚨 *Site Down Alert*\n\n" .
                        "*Alert*: The monitored site \"" . $this->telegramService->escapeMarkdownV2($site->name) . "\" appears to be offline\\.\n\n";
                }

                $message .= "*Site Details:*\n" .
                    "*Site Name*: " . $this->telegramService->escapeMarkdownV2($site->name) . "\n" .
                    "*URL*: " . $this->telegramService->escapeMarkdownV2($site->url) . "\n" .
                    "*ISP*: " . $this->telegramService->escapeMarkdownV2($site->isp?->name ?? 'N/A') . "\n" .
                    "*Last Checked*: " . $this->telegramService->escapeMarkdownV2(TimezoneService::formatForTelegram(now())) . "\n" .
                    "*Last Downtime*: " . $this->telegramService->escapeMarkdownV2(optional($site->last_downtime_at)->diffForHumans()) . "\n" .
                    "*Consecutive Failures*: " . $this->telegramService->escapeMarkdownV2((string)$site->consecutive_failures);

                // Add last error information if available
                if ($lastError) {
                    $message .= "\n\n" .
                        "*Last Error*: " . $this->telegramService->escapeMarkdownV2($lastError->error_message) . "\n" .
                        "*Error Type*: " . $this->telegramService->escapeMarkdownV2($lastError->error_type) . "\n" .
                        "*Error Code*: " . $this->telegramService->escapeMarkdownV2($lastError->error_code) . "\n" .
                        "*Error Time*: " . $this->telegramService->escapeMarkdownV2(TimezoneService::formatForTelegram($lastError->occurred_at));
                }

                $message .= "\n\n" .
                    "_Please investigate this issue as soon as possible\\._";

                // Send to Telegram using TelegramService
                $result = $this->telegramService->sendDefaultMessage($message);

                if (!$result['success']) {
                    Log::error("Failed to send Telegram message: " . ($result['error'] ?? 'Unknown error'));
                } else {
                    Log::info(($isReminder ? "Reminder" : "Down") . " Telegram alert sent for: {$site->name}");
                }

                // Update last alert sent time
                $site->last_alert_sent_at = now();
                $site->save();
            } else {
                Log::info("Telegram notifications disabled - skipping Telegram alert for: {$site->name}");
            }
        } catch (\Exception $e) {
            Log::error("Failed to send down alert for {$site->name}: {$e->getMessage()}");
        }
    }

    /**
     * Send up alert email
     */
    protected function sendUpAlert(MonitoredSystem $site, float $responseTime, int $statusCode): void
    {
        try {
            // Send email alert only if email notifications are enabled
            if (is_feature_enabled('send_monitored_site_email')) {
                Mail::to($this->alertEmail)
                    ->send(new SiteUpAlert($site));
                Log::info("Up email alert sent for: {$site->name}");
            } else {
                Log::info("Email notifications disabled - skipping email alert for: {$site->name}");
            }

            // Send Telegram notification only if Telegram notifications are enabled
            if (is_feature_enabled('send_monitored_site_notifications')) {
                $message = "✅ *Site Back Online*\n\n" .
                    "*Update*: The monitored site \"" . $this->telegramService->escapeMarkdownV2($site->name) . "\" is now back online\\.\n\n" .
                    "*Site Details:*\n" .
                    "*Site Name*: " . $this->telegramService->escapeMarkdownV2($site->name) . "\n" .
                    "*URL*: " . $this->telegramService->escapeMarkdownV2($site->url) . "\n" .
                    "*ISP*: " . $this->telegramService->escapeMarkdownV2($site->isp?->name ?? 'N/A') . "\n" .
                    "*Checked At*: " . $this->telegramService->escapeMarkdownV2(TimezoneService::formatForTelegram(now())) . "\n" .
                    "*Response Time*: " . $this->telegramService->escapeMarkdownV2(round($responseTime, 2)) . " ms\n" .
                    "*Status Code*: " . $this->telegramService->escapeMarkdownV2($statusCode) . "\n\n" .
                    "_No further action required\\._";

                // Send to Telegram using TelegramService
                $result = $this->telegramService->sendDefaultMessage($message);

                if (!$result['success']) {
                    Log::error("Failed to send Telegram message: " . ($result['error'] ?? 'Unknown error'));
                } else {
                    Log::info("Up Telegram alert sent for: {$site->name}");
                }
            } else {
                Log::info("Telegram notifications disabled - skipping Telegram alert for: {$site->name}");
            }
        } catch (\Exception $e) {
            Log::error("Failed to send up alert for {$site->name}: {$e->getMessage()}");
        }
    }

    /**
     * Add a new site to monitor
     */
    /**
     * Add a new system to monitor
     * @param string $name
     * @param string $url
     * @param string $type
     * @param string|null $notes
     * @return MonitoredSystem
     */
    public function addSite(string $name, string $url, string $type = 'Website', ?string $notes = null): MonitoredSystem
    {
        return MonitoredSystem::create([
            'name' => $name,
            'url' => $this->normalizeUrl($url),
            'type' => $type,
            'status' => 'Up',
            'uptime_30d' => null,
            'notes' => $notes,
            'is_active' => true,
        ]);
    }

    /**
     * Calculate and update uptime for a monitored system
     */
    protected function calculateAndUpdateUptime(MonitoredSystem $site): void
    {
        $thirtyDaysAgo = now()->subDays(30);
        $logs = MonitoredSystemStatusLog::where('monitored_system_id', $site->id)
            ->where('checked_at', '>=', $thirtyDaysAgo)
            ->orderBy('checked_at')
            ->get(['status', 'checked_at']);

        if ($logs->isEmpty()) {
            $site->uptime_30d = null;
            return;
        }

        $firstLog = $logs->first();
        $lastLog = $logs->last();
        $observedSeconds = $firstLog->checked_at->diffInSeconds($lastLog->checked_at);

        if ($logs->count() < self::UPTIME_BASELINE_MIN_CHECKS || $observedSeconds < self::UPTIME_BASELINE_MIN_SECONDS) {
            $site->uptime_30d = null;
            return;
        }

        $totalTime = 30 * 24 * 60 * 60; // 30 days in seconds
        $upTime = 0;

        // If the first log is after 30 days ago, assume the site was in that state from 30 days ago
        if ($firstLog->checked_at->isAfter($thirtyDaysAgo)) {
            $initialPeriod = $thirtyDaysAgo->diffInSeconds($firstLog->checked_at);
            if ($firstLog->status === 'Up') {
                $upTime += $initialPeriod;
            }
        }

        // Calculate time spent in each status between consecutive checks
        for ($i = 0; $i < $logs->count() - 1; $i++) {
            $current = $logs[$i];
            $next = $logs[$i + 1];
            $interval = $current->checked_at->diffInSeconds($next->checked_at);
            if ($current->status === 'Up') {
                $upTime += $interval;
            }
        }

        // Add time from last check to now
        $lastCheck = $lastLog;
        $lastInterval = $lastCheck->checked_at->diffInSeconds(now());
        if ($lastCheck->status === 'Up') {
            $upTime += $lastInterval;
        }

        $site->uptime_30d = round(($upTime / $totalTime) * 100, 2);
    }

    /**
     * Normalize URL format
     */
    protected function normalizeUrl(string $url): string
    {
        if (!preg_match('/^https?:\/\//', $url)) {
            $url = 'https://' . $url;
        }

        return rtrim($url, '/');
    }
}
