<?php

namespace Tests\Unit;

use App\Models\Alert;
use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemStatusLog;
use App\Models\UptimeLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MonitoredSystemTest extends TestCase
{
    use RefreshDatabase;

    public function test_monitored_system_can_be_created()
    {
        $system = MonitoredSystem::create([
            'name' => 'Test System',
            'url' => 'https://example.com',
            'type' => 'Website',
            'status' => 'Up',
            'is_active' => true,
            'is_online' => true,
        ]);

        $this->assertInstanceOf(MonitoredSystem::class, $system);
        $this->assertEquals('Test System', $system->name);
        $this->assertEquals('https://example.com', $system->url);
        $this->assertEquals('Website', $system->type);
        $this->assertTrue($system->is_active);
        $this->assertTrue($system->is_online);
    }

    public function test_fillable_attributes()
    {
        $fillable = [
            'name', 'url', 'type', 'status', 'uptime_30d', 'notes',
            'is_active', 'is_online', 'last_checked_at', 'last_downtime_at',
            'consecutive_failures', 'response_times'
        ];

        $system = new MonitoredSystem();
        $this->assertEquals($fillable, $system->getFillable());
    }

    public function test_casts_attributes_correctly()
    {
        $system = MonitoredSystem::create([
            'name' => 'Test System',
            'url' => 'https://example.com',
            'type' => 'Website',
            'status' => 'Up',
            'is_active' => '1', // String input
            'is_online' => '0', // String input
            'uptime_30d' => '99.99',
            'response_times' => ['100', '150', '200'],
            'last_checked_at' => '2023-01-01 12:00:00',
        ]);

        $this->assertTrue(is_bool($system->is_active));
        $this->assertTrue(is_bool($system->is_online));
        $this->assertTrue($system->is_active);
        $this->assertFalse($system->is_online);
        $this->assertIsArray($system->response_times);
        $this->assertInstanceOf(\Carbon\Carbon::class, $system->last_checked_at);
        $this->assertEquals('99.99', $system->uptime_30d);
    }

    public function test_has_uptime_logs_relationship()
    {
        $system = MonitoredSystem::create([
            'name' => 'Test System',
            'url' => 'https://example.com',
            'type' => 'Website',
            'status' => 'Up',
            'is_active' => true,
        ]);

        UptimeLog::create([
            'system_id' => $system->id,
            'log_date' => now()->toDateString(),
            'uptime_percent' => 99.5,
        ]);

        $this->assertCount(1, $system->uptimeLogs);
        $this->assertInstanceOf(UptimeLog::class, $system->uptimeLogs->first());
    }

    public function test_has_alerts_relationship()
    {
        $system = MonitoredSystem::create([
            'name' => 'Test System',
            'url' => 'https://example.com',
            'type' => 'Website',
            'status' => 'Up',
            'is_active' => true,
        ]);

        Alert::create([
            'system_id' => $system->id,
            'type' => 'site_down',
            'message' => 'Site is down',
            'created_at' => now(),
        ]);

        $this->assertCount(1, $system->alerts);
        $this->assertInstanceOf(Alert::class, $system->alerts->first());
    }

    public function test_has_status_logs_relationship()
    {
        $system = MonitoredSystem::create([
            'name' => 'Test System',
            'url' => 'https://example.com',
            'type' => 'Website',
            'status' => 'Up',
            'is_active' => true,
        ]);

        MonitoredSystemStatusLog::create([
            'monitored_system_id' => $system->id,
            'status' => 'Up',
            'checked_at' => now(),
            'response_time' => 100,
            'status_code' => 200,
        ]);

        $this->assertCount(1, $system->statusLogs);
        $this->assertInstanceOf(MonitoredSystemStatusLog::class, $system->statusLogs->first());
    }

    public function test_add_response_time()
    {
        $system = MonitoredSystem::create([
            'name' => 'Test System',
            'url' => 'https://example.com',
            'type' => 'Website',
            'status' => 'Up',
            'is_active' => true,
        ]);

        $system->addResponseTime(100.5);
        $system->addResponseTime(150.2);
        $system->addResponseTime(200.8);

        $this->assertEquals([200.8, 150.2, 100.5], $system->response_times);
    }

    public function test_add_response_time_limits_to_ten_entries()
    {
        $system = MonitoredSystem::create([
            'name' => 'Test System',
            'url' => 'https://example.com',
            'type' => 'Website',
            'status' => 'Up',
            'is_active' => true,
        ]);

        // Add 12 response times
        for ($i = 1; $i <= 12; $i++) {
            $system->addResponseTime($i * 10);
        }

        $this->assertCount(10, $system->response_times);
        // Should have the last 10 entries (30, 40, 50, ..., 120)
        $this->assertEquals(120, $system->response_times[0]); // Most recent
        $this->assertEquals(30, $system->response_times[9]); // Oldest kept
    }

    public function test_calculate_average_response_time()
    {
        $system = MonitoredSystem::create([
            'name' => 'Test System',
            'url' => 'https://example.com',
            'type' => 'Website',
            'status' => 'Up',
            'is_active' => true,
            'response_times' => [100, 200, 300],
        ]);

        $average = $system->averageResponseTime();
        $this->assertEquals(200, $average);
    }

    public function test_average_response_time_returns_zero_for_empty_array()
    {
        $system = MonitoredSystem::create([
            'name' => 'Test System',
            'url' => 'https://example.com',
            'type' => 'Website',
            'status' => 'Up',
            'is_active' => true,
        ]);

        $average = $system->averageResponseTime();
        $this->assertEquals(0, $average);
    }

    public function test_mark_online()
    {
        $system = MonitoredSystem::create([
            'name' => 'Test System',
            'url' => 'https://example.com',
            'type' => 'Website',
            'status' => 'Down',
            'is_active' => true,
            'is_online' => false,
            'consecutive_failures' => 3,
        ]);

        $system->markOnline(150.5);

        $system->refresh();
        $this->assertTrue($system->is_online);
        $this->assertEquals('Up', $system->status);
        $this->assertEquals(0, $system->consecutive_failures);
        $this->assertNotNull($system->last_checked_at);
        $this->assertContains(150.5, $system->response_times);
    }

    public function test_mark_offline()
    {
        $system = MonitoredSystem::create([
            'name' => 'Test System',
            'url' => 'https://example.com',
            'type' => 'Website',
            'status' => 'Up',
            'is_active' => true,
            'is_online' => true,
            'consecutive_failures' => 0,
        ]);

        $system->markOffline();

        $system->refresh();
        $this->assertFalse($system->is_online);
        $this->assertEquals(1, $system->consecutive_failures);
        $this->assertNotNull($system->last_checked_at);
        $this->assertNotNull($system->last_downtime_at);
    }

    public function test_mark_offline_increments_consecutive_failures()
    {
        $system = MonitoredSystem::create([
            'name' => 'Test System',
            'url' => 'https://example.com',
            'type' => 'Website',
            'status' => 'Down',
            'is_active' => true,
            'is_online' => false,
            'consecutive_failures' => 2,
        ]);

        $system->markOffline();

        $system->refresh();
        $this->assertEquals(3, $system->consecutive_failures);
    }

    public function test_mark_offline_preserves_last_downtime_when_already_offline()
    {
        $originalDowntime = now()->subHours(2);
        $system = MonitoredSystem::create([
            'name' => 'Test System',
            'url' => 'https://example.com',
            'type' => 'Website',
            'status' => 'Down',
            'is_active' => true,
            'is_online' => false,
            'consecutive_failures' => 1,
            'last_downtime_at' => $originalDowntime,
        ]);

        $system->markOffline();

        $system->refresh();
        $this->assertEquals($originalDowntime->format('Y-m-d H:i:s'), $system->last_downtime_at->format('Y-m-d H:i:s'));
    }
}