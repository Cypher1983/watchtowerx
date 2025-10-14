<?php

namespace App\Console\Commands;

use App\Services\UrlMonitorService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class MonitorUrls extends Command
{
    protected $signature = 'monitor:urls 
                           {--site= : Monitor specific site by ID}
                           {--add= : Add new site to monitor (format: "name,url")}
                           {--list : List all monitored sites}';
    
    protected $description = 'Monitor URLs and send email alerts when sites go offline';

    public function handle(UrlMonitorService $monitorService): int
    {
        try {
            if ($this->option('list')) {
                return $this->listSites();
            }

            if ($this->option('add')) {
                return $this->addSite($monitorService);
            }

            if ($siteId = $this->option('site')) {
                return $this->monitorSpecificSite($monitorService, $siteId);
            }

            return $this->monitorAllSites($monitorService);
        } catch (\Illuminate\Database\QueryException $e) {
            $this->error("Database error: {$e->getMessage()}");
            return 1;
        } catch (\Exception $e) {
            $this->error("Unexpected error: {$e->getMessage()}");
            return 1;
        }
    }

    protected function monitorAllSites(UrlMonitorService $monitorService): int
    {
        $this->info('🔍 Starting URL monitoring...');
        
        try {
            $results = $monitorService->monitorAllSites();
        } catch (\Exception $e) {
            $this->error("Error monitoring sites: {$e->getMessage()}");
            return 1;
        }
        
        if (empty($results)) {
            $this->warn('No active sites to monitor. Use --add option to add sites.');
            return 0;
        }

        $this->displayResults($results);
        
        // Fail if any site is offline
        $offline = collect($results)->where('status', 'offline');
        if ($offline->isNotEmpty()) {
            $this->error("Monitoring failed: {$offline->count()} site(s) offline.");
            return 1;
        }
        
        return 0;
    }

    protected function monitorSpecificSite(UrlMonitorService $monitorService, $siteId): int
    {
        if (!is_numeric($siteId)) {
            $this->error("Site ID must be a valid number.");
            return 1;
        }

    $site = \App\Models\MonitoredSystem::find($siteId);
        
        if (!$site) {
            $this->error("Site with ID {$siteId} not found.");
            return 1;
        }

        $this->info("Monitoring site: {$site->name}");
        
        $result = $monitorService->monitorSite($site);
        $this->displayResults([$result]);
        
        // Fail if the site is offline
        if ($result['status'] === 'offline') {
            $this->error("Monitoring failed: Site {$site->name} is offline.");
            return 1;
        }
        
        return 0;
    }

    protected function addSite(UrlMonitorService $monitorService): int
    {
        $input = $this->option('add');
        $parts = explode(',', $input, 2);
        
        if (count($parts) !== 2) {
            $this->error('Invalid format. Use: --add="Site Name,https://example.com"');
            return 1;
        }

        [$name, $url] = array_map('trim', $parts);
        
        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            $this->error('Invalid URL format. Please provide a valid URL (e.g., https://example.com).');
            return 1;
        }

        try {
            $site = $monitorService->addSite($name, $url);
            $this->info("Added site: {$site->name} ({$site->url})");
            return 0;
        } catch (\Exception $e) {
            $this->error("Failed to add site: {$e->getMessage()}");
            return 1;
        }
    }

    protected function listSites(): int
    {
    $sites = \App\Models\MonitoredSystem::where('type', 'Website')->get();
        
        if ($sites->isEmpty()) {
            $this->info('No sites configured for monitoring.');
            return 0;
        }

        $this->table(
            ['ID', 'Name', 'URL', 'Status', 'Active', 'Last Checked', 'Failures'],
            $sites->map(function ($site) {
                return [
                    $site->id ?? 'N/A',
                    $site->name ?? 'Unnamed Site',
                    $site->url ?? 'No URL',
                    $site->is_online ? 'Online' : 'Offline',
                    $site->is_active == 1 ? 'Yes' : 'No',
                    $site->last_checked_at?->diffForHumans() ?? 'Never',
                    $site->consecutive_failures ?? 0,
                ];
            })
        );

        return 0;
    }

    protected function displayResults(array $results): void
    {
        $online = collect($results)->where('status', 'online');
        $offline = collect($results)->where('status', 'offline');

        Log::info('URL Monitoring Results', [
            'online_count' => $online->count(),
            'offline_count' => $offline->count(),
            'details' => $results,
        ]);

        $this->newLine();
        $this->info("Online sites: {$online->count()}");
        $this->error("Offline sites: {$offline->count()}");
        $this->newLine();

        if ($offline->isNotEmpty()) {
            $this->error('Offline Sites:');
            foreach ($offline as $result) {
                $errorMessage = $result['error'];
                if (str_contains($errorMessage, 'cURL error 7')) {
                    $errorMessage .= ' (Possible causes: Server is down, firewall blocking port 443, or DNS resolution failure. Check server status or network configuration.)';
                }
                $this->line("  • {$result['site']} - {$errorMessage} (Failures: {$result['consecutive_failures']})");
            }
            $this->newLine();
        }

        if ($online->isNotEmpty()) {
            $this->info('Online Sites:');
            foreach ($online as $result) {
                $responseTime = isset($result['response_time']) 
                    ? ' (' . number_format($result['response_time'], 2) . 'ms)' 
                    : ' (Unknown response time)';
                $this->line("  • {$result['site']}{$responseTime}");
            }
        }
    }
}