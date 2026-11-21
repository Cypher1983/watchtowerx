<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\EmailProcessing;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;

class EmailProcessedService
{
    /**
     * Record email processing by incrementing count for the same date and hour,
     * or creating a new record if it doesn't exist.
     *
     * @param int $emailCount Number of emails processed (default: 1)
     * @param Carbon|null $processTime Optional custom time (defaults to now)
     * @return EmailProcessing
     */
    public function recordEmailProcessed(int $emailCount = 1, ?Carbon $processTime = null): EmailProcessing
    {
        $processTime = $processTime ?? now();
        $processDate = $processTime->toDateString();
        $hour = $processTime->hour;

        // Find existing record for the same date and hour
        $emailProcessing = EmailProcessing::where('process_date', $processDate)
            ->where('hour', $hour)
            ->first();

        if ($emailProcessing) {
            // Increment the existing count
            $emailProcessing->increment('emails_processed', $emailCount);
        } else {
            // Create a new record
            $emailProcessing = EmailProcessing::create([
                'process_date' => $processDate,
                'hour' => $hour,
                'emails_processed' => $emailCount,
            ]);
        }

        return $emailProcessing;
    }

    /**
     * Get email processing statistics for a specific date.
     *
     * @param string $date Date in Y-m-d format
     * @return \Illuminate\Database\Eloquent\Collection
     */
    public function getProcessingStatsForDate(string $date): Collection
    {
        return EmailProcessing::where('process_date', $date)
            ->orderBy('hour')
            ->get();
    }

    /**
     * Get total emails processed for a specific date.
     *
     * @param string $date Date in Y-m-d format
     * @return int
     */
    public function getTotalEmailsForDate(string $date): int
    {
        return EmailProcessing::where('process_date', $date)
            ->sum('emails_processed');
    }

    /**
     * Get email processing statistics for a date range.
     *
     * @param string $startDate Start date in Y-m-d format
     * @param string $endDate End date in Y-m-d format
     * @return \Illuminate\Database\Eloquent\Collection
     */
    public function getProcessingStatsForDateRange(string $startDate, string $endDate): Collection
    {
        return EmailProcessing::whereBetween('process_date', [$startDate, $endDate])
            ->orderBy('process_date')
            ->orderBy('hour')
            ->get();
    }
}