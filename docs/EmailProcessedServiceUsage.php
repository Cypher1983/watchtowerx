<?php

/**
 * EmailProcessedService Usage Examples
 * 
 * This file demonstrates how to use the EmailProcessedService to track email processing.
 */

use App\Services\EmailProcessedService;
use Carbon\Carbon;

// Example 1: Basic usage - record 1 email processed now
$emailService = new EmailProcessedService();
$result = $emailService->recordEmailProcessed();

// Example 2: Record multiple emails processed now
$result = $emailService->recordEmailProcessed(5);

// Example 3: Record emails with a specific timestamp
$customTime = Carbon::parse('2025-10-20 14:30:00');
$result = $emailService->recordEmailProcessed(3, $customTime);

// Example 4: Get processing statistics for a specific date
$stats = $emailService->getProcessingStatsForDate('2025-10-20');
foreach ($stats as $stat) {
    echo "Hour {$stat->hour}: {$stat->emails_processed} emails processed\n";
}

// Example 5: Get total emails processed for a date
$total = $emailService->getTotalEmailsForDate('2025-10-20');
echo "Total emails processed today: {$total}\n";

// Example 6: Get processing stats for a date range
$rangeStats = $emailService->getProcessingStatsForDateRange('2025-10-15', '2025-10-20');
foreach ($rangeStats as $stat) {
    echo "Date {$stat->process_date} Hour {$stat->hour}: {$stat->emails_processed} emails\n";
}

/**
 * Usage in Laravel Commands:
 * 
 * In your email monitoring commands (like MonitorSanralEmail or MonitorRASupportEmail),
 * inject the service in the constructor and use it like this:
 * 
 * public function __construct(TelegramService $telegramService, EmailProcessedService $emailProcessedService)
 * {
 *     parent::__construct();
 *     $this->telegramService = $telegramService;
 *     $this->emailProcessedService = $emailProcessedService;
 * }
 * 
 * public function handle()
 * {
 *     // ... your email processing logic ...
 *     
 *     // After processing emails, record the count
 *     if (count($messages) > 0) {
 *         $this->emailProcessedService->recordEmailProcessed(count($messages));
 *     }
 * }
 */