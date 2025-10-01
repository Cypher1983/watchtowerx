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