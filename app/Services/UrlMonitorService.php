<?php

namespace App\Services;

use App\Models\MonitoredSite;
use App\Mail\SiteDownAlert;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;

class UrlMonitorService
{
    protected int $timeoutSeconds = 10;
    protected array $validStatusCodes = [200, 201, 202, 204, 301, 302, 304];

    public function __construct(
        protected string $alertEmail = 'rasupport@consulteaze.com'
    ) {}

    /**
     * Monitor all active sites
     */
    public function monitorAllSites(): array
    {
        $results = [];
        
        MonitoredSite::where('is_active', true)->each(function ($site) use (&$results) {
            $results[] = $this->monitorSite($site);
        });

        return $results;
    }

    /**
     * Monitor a specific site
     */
    public function monitorSite(MonitoredSite $site): array
    {
        $startTime = microtime(true);
        
        try {
            Log::info("Checking site: {$site->name} ({$site->url})");
            
            $response = Http::timeout($this->timeoutSeconds)
                ->get($site->url);
            
            $responseTime = (microtime(true) - $startTime) * 1000; // Convert to milliseconds
            $statusCode = $response->status();
            
            if (in_array($statusCode, $this->validStatusCodes)) {
                $this->handleSiteOnline($site, $responseTime, $statusCode);
                return [
                    'site' => $site->name,
                    'url' => $site->url,
                    'status' => 'online',
                    'response_time' => round($responseTime, 2),
                    'status_code' => $statusCode,
                ];
            } else {
                $this->handleSiteOffline($site, "HTTP {$statusCode}");
                return [
                    'site' => $site->name,
                    'url' => $site->url,
                    'status' => 'offline',
                    'error' => "HTTP {$statusCode}",
                    'consecutive_failures' => $site->consecutive_failures,
                ];
            }
            
        } catch (\Exception $e) {
            $this->handleSiteOffline($site, $e->getMessage());
            return [
                'site' => $site->name,
                'url' => $site->url,
                'status' => 'offline',
                'error' => $e->getMessage(),
                'consecutive_failures' => $site->consecutive_failures,
            ];
        }
    }

    /**
     * Handle when a site is online
     */
    protected function handleSiteOnline(MonitoredSite $site, float $responseTime, int $statusCode): void
    {
        $wasOffline = !$site->is_online;
        
        $site->markOnline($responseTime);
        
        if ($wasOffline) {
            Log::info("Site back online: {$site->name} ({$site->url})");
            // Optionally send "site back up" email here

            $escape = function ($text) {
                    // Escape all MarkdownV2 special characters, including the pipe '|'
                    return preg_replace('/([_*\[\]()~`>#+\-=|{}\.!])/', '\\\\$1', $text);
                };

                $escapedUrl = $escape($site->url);
                // Escape '|' for both URL and link text
                $escapedUrlForLink = str_replace('|', '\\|', $escapedUrl);

                $message = "✅ *Site Back Online*\n\n" .
                    "*Update*: The monitored site \\\"" . $escape($site->name) . "\\\" is now back online\\.\n\n" .
                    "*Site Details:*\n" .
                    "*Site Name*: " . $escape($site->name) . "\n" .
                    "*URL*: [" . $escapedUrlForLink . "](" . $escapedUrl . ")\n" .
                    "*Checked At*: " . $escape(now('UTC')->format('Y-m-d H:i:s')) . " UTC\n" .
                    "*Response Time*: " . $escape(round($responseTime, 2)) . " ms\n" .
                    "*Status Code*: " . $escape($statusCode) . "\n\n" .
                    "_No further action required\\._";

                    // Send to Telegram
                    $response = Http::post("https://api.telegram.org/bot".config('app.telegram_support_bot_token')."/sendMessage", [
                        'chat_id' => config('app.telegram_support_chat_id'),
                        'text' => $message, // No additional escaping needed
                        'parse_mode' => 'MarkdownV2',
                    ]);

                    if ($response->failed()) {
                        Log::error("Telegram error: ".$response->body());
                    } else {
                        Log::info("Message sent to Telegram!");
                    }
        }
        
        Log::info("Site online: {$site->name} - {$responseTime}ms - HTTP {$statusCode}");
    }

    /**
     * Handle when a site is offline
     */
    protected function handleSiteOffline(MonitoredSite $site, string $error): void
    {
        $wasOnline = $site->is_online;
        
        $site->markOffline();
        
        Log::warning("Site offline: {$site->name} ({$site->url}) - {$error}");
        
        // Send alert email on every failure
        $this->sendDownAlert($site);
    }

    /**
     * Send down alert email
     */
    protected function sendDownAlert(MonitoredSite $site): void
    {
        try {
            Mail::to($this->alertEmail)
                ->send(new SiteDownAlert($site));

                //compile message for telegram

                $escape = function ($text) {
                    // Escape all MarkdownV2 special characters, including the pipe '|'
                    return preg_replace('/([_*\[\]()~`>#+\-=|{}\.!])/', '\\\\$1', $text);
                };

                $escapedUrl = $escape($site->url);
                // Escape '|' for both URL and link text
                $escapedUrlForLink = str_replace('|', '\\|', $escapedUrl);

                $message = "🚨 *Site Down Alert*\n\n" .
                    "*Alert*: The monitored site \\\"" . $escape($site->name) . "\\\" appears to be offline\\.\n\n" .
                    "*Site Details:*\n" .
                    "*Site Name*: " . $escape($site->name) . "\n" .
                    "*URL*: [" . $escapedUrlForLink . "](" . $escapedUrl . ")\n" .
                    "*Last Checked*: " . $escape(now('UTC')->format('Y-m-d H:i:s')) . " UTC\n" .
                    "*First Detected Down*: " . $escape(optional($site->first_detected_down)->diffForHumans()) . "\n" .
                    "*Consecutive Failures*: " . $escape($site->consecutive_failures) . "\n\n" .
                    "_Please investigate this issue as soon as possible\\._";

                    // Send to Telegram
                    $response = Http::post("https://api.telegram.org/bot".config('app.telegram_support_bot_token')."/sendMessage", [
                        'chat_id' => config('app.telegram_support_chat_id'),
                        'text' => $message, // No additional escaping needed
                        'parse_mode' => 'MarkdownV2',
                    ]);

                    if ($response->failed()) {
                        Log::error("Telegram error: ".$response->body());
                    } else {
                        Log::info("Message sent to Telegram!");
                    }

            Log::info("Down alert sent for: {$site->name}");
        } catch (\Exception $e) {
            Log::error("Failed to send down alert for {$site->name}: {$e->getMessage()}");
        }
    }

    /**
     * Add a new site to monitor
     */
    public function addSite(string $name, string $url): MonitoredSite
    {
        return MonitoredSite::create([
            'name' => $name,
            'url' => $this->normalizeUrl($url),
            'is_active' => true,
        ]);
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