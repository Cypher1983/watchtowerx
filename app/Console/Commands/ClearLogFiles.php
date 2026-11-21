<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;

class ClearLogFiles extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'logs:clear {--keep-files : Keep log files but clear their contents}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Clear all log files in storage/logs directory';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $logsPath = storage_path('logs');
        $keepFiles = $this->option('keep-files');
        
        if (!File::isDirectory($logsPath)) {
            $this->error('Logs directory does not exist.');
            return 1;
        }

        $logFiles = File::glob($logsPath . '/*.log');
        
        if (empty($logFiles)) {
            $this->info('No log files found to clear.');
            return 0;
        }

        $this->info('Found ' . count($logFiles) . ' log file(s) to clear.');

        $clearedCount = 0;
        $errorCount = 0;

        foreach ($logFiles as $logFile) {
            $fileName = basename($logFile);
            
            try {
                if ($keepFiles) {
                    // Clear contents but keep the file
                    File::put($logFile, '');
                    $this->line("✓ Cleared contents of: {$fileName}");
                } else {
                    // Delete the file completely
                    File::delete($logFile);
                    $this->line("✓ Deleted: {$fileName}");
                }
                $clearedCount++;
            } catch (\Exception $e) {
                $this->error("✗ Failed to clear {$fileName}: " . $e->getMessage());
                $errorCount++;
            }
        }

        // Summary
        if ($errorCount === 0) {
            $action = $keepFiles ? 'cleared' : 'deleted';
            $this->info("Successfully {$action} {$clearedCount} log file(s).");
            
            // Log the action (to a new log file)
            Log::info("Log files {$action} by scheduled task", [
                'files_processed' => $clearedCount,
                'action' => $action,
                'executed_at' => now()->toISOString()
            ]);
        } else {
            $this->warn("Completed with {$errorCount} error(s). {$clearedCount} file(s) processed successfully.");
        }

        return $errorCount > 0 ? 1 : 0;
    }
}