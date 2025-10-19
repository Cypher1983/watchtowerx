<?php

namespace App\Console\Commands;

use App\Services\UrlMonitorService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class MonitorUrls extends Command
{
    protected $signature = 'monitor:urls';
    
    protected $description = 'Monitor URLs and send email alerts when sites go offline';

    public function handle(UrlMonitorService $monitorService): int
    {
        try {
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