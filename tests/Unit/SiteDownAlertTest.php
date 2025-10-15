<?php

namespace Tests\Unit;

use Tests\TestCase;
use App\Mail\SiteDownAlert;
use App\Models\MonitoredSystem;

class SiteDownAlertTest extends TestCase
{
    public function test_site_down_alert_envelope(): void
    {
        // Create a mock monitored system
        $site = new MonitoredSystem([
            'name' => 'Test Site',
            'url' => 'https://example.com',
            'type' => 'Website',
            'status' => 'Down',
            'is_active' => true,
            'is_online' => false,
            'last_checked_at' => now(),
            'last_downtime_at' => now()->subMinutes(30),
            'consecutive_failures' => 3,
        ]);

        // Create the SiteDownAlert
        $alert = new SiteDownAlert($site);

        // Test the envelope
        $envelope = $alert->envelope();
        $this->assertEquals("🚨 Site Down Alert: Test Site", $envelope->subject);
    }

    public function test_site_down_alert_content(): void
    {
        // Create a mock monitored system
        $site = new MonitoredSystem([
            'name' => 'Test Site',
            'url' => 'https://example.com',
            'type' => 'Website',
            'status' => 'Down',
            'is_active' => true,
            'is_online' => false,
            'last_checked_at' => now(),
            'last_downtime_at' => now()->subMinutes(30),
            'consecutive_failures' => 3,
        ]);

        // Create the SiteDownAlert
        $alert = new SiteDownAlert($site);

        // Test the content
        $content = $alert->content();
        $this->assertEquals('emails.site-down-alert', $content->view);
        $this->assertArrayHasKey('site', $content->with);
        $this->assertArrayHasKey('downtime', $content->with);
        $this->assertEquals($site->name, $content->with['site']->name);
        $this->assertNotEmpty($content->with['downtime']);
    }
}
