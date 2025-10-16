<?php

namespace Tests\Unit;

use Tests\TestCase;
use App\Mail\SiteUpAlert;
use App\Models\MonitoredSystem;

class SiteUpAlertTest extends TestCase
{
    public function test_site_up_alert_envelope(): void
    {
        // Create a mock monitored system
        $site = new MonitoredSystem([
            'name' => 'Test Site',
            'url' => 'https://example.com',
            'type' => 'Website',
            'status' => 'Up',
            'is_active' => true,
            'is_online' => true,
        ]);

        // Create the SiteUpAlert
        $alert = new SiteUpAlert($site);

        // Test the envelope
        $envelope = $alert->envelope();
        $this->assertEquals("✅ Site Recovery Alert: Test Site", $envelope->subject);
    }

    public function test_site_up_alert_content(): void
    {
        // Create a mock monitored system with response times
        $site = new MonitoredSystem([
            'name' => 'Test Site',
            'url' => 'https://example.com',
            'type' => 'Website',
            'status' => 'Up',
            'is_active' => true,
            'is_online' => true,
            'response_times' => [100, 120, 90],
        ]);

        // Create the SiteUpAlert
        $alert = new SiteUpAlert($site);

        // Test the content
        $content = $alert->content();
        $this->assertEquals('emails.site-up-alert', $content->view);
        $this->assertArrayHasKey('site', $content->with);
        $this->assertArrayHasKey('downtime_duration', $content->with);
        $this->assertArrayHasKey('average_response_time', $content->with);
        $this->assertEquals($site->name, $content->with['site']->name);
        $this->assertEquals(103.33, $content->with['average_response_time']);
    }
}