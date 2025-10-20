<?php

namespace Tests\Unit\Services;

use Tests\TestCase;
use App\Services\EmailProcessedService;
use App\Models\EmailProcessing;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;

class EmailProcessedServiceTest extends TestCase
{
    use RefreshDatabase;

    protected EmailProcessedService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new EmailProcessedService();
    }

    /** @test */
    public function it_creates_new_email_processing_record()
    {
        $testTime = Carbon::parse('2025-10-20 14:30:00');
        
        $result = $this->service->recordEmailProcessed(5, $testTime);

        $this->assertInstanceOf(EmailProcessing::class, $result);
        $this->assertEquals('2025-10-20', $result->process_date);
        $this->assertEquals(14, $result->hour);
        $this->assertEquals(5, $result->emails_processed);
    }

    /** @test */
    public function it_increments_existing_email_processing_record()
    {
        $testTime = Carbon::parse('2025-10-20 14:30:00');
        
        // Create initial record
        $this->service->recordEmailProcessed(3, $testTime);
        
        // Add more emails in the same hour
        $result = $this->service->recordEmailProcessed(2, $testTime);

        $this->assertEquals(5, $result->emails_processed);
        
        // Verify only one record exists
        $this->assertEquals(1, EmailProcessing::count());
    }

    /** @test */
    public function it_creates_separate_records_for_different_hours()
    {
        $testTime1 = Carbon::parse('2025-10-20 14:30:00');
        $testTime2 = Carbon::parse('2025-10-20 15:30:00');
        
        $this->service->recordEmailProcessed(3, $testTime1);
        $this->service->recordEmailProcessed(2, $testTime2);

        $this->assertEquals(2, EmailProcessing::count());
        
        $records = EmailProcessing::orderBy('hour')->get();
        $this->assertEquals(14, $records[0]->hour);
        $this->assertEquals(3, $records[0]->emails_processed);
        $this->assertEquals(15, $records[1]->hour);
        $this->assertEquals(2, $records[1]->emails_processed);
    }

    /** @test */
    public function it_gets_processing_stats_for_date()
    {
        $testDate = '2025-10-20';
        $testTime1 = Carbon::parse('2025-10-20 14:30:00');
        $testTime2 = Carbon::parse('2025-10-20 15:30:00');
        
        $this->service->recordEmailProcessed(3, $testTime1);
        $this->service->recordEmailProcessed(2, $testTime2);

        $stats = $this->service->getProcessingStatsForDate($testDate);

        $this->assertEquals(2, $stats->count());
        $this->assertEquals(14, $stats[0]->hour);
        $this->assertEquals(15, $stats[1]->hour);
    }

    /** @test */
    public function it_gets_total_emails_for_date()
    {
        $testDate = '2025-10-20';
        $testTime1 = Carbon::parse('2025-10-20 14:30:00');
        $testTime2 = Carbon::parse('2025-10-20 15:30:00');
        
        $this->service->recordEmailProcessed(3, $testTime1);
        $this->service->recordEmailProcessed(2, $testTime2);

        $total = $this->service->getTotalEmailsForDate($testDate);

        $this->assertEquals(5, $total);
    }

    /** @test */
    public function it_defaults_to_current_time_when_no_time_provided()
    {
        $result = $this->service->recordEmailProcessed(1);

        $this->assertEquals(now()->toDateString(), $result->process_date);
        $this->assertEquals(now()->hour, $result->hour);
    }
}