<?php

namespace Tests\Unit;

use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemStatusLog;
use App\Services\MonitoredSystemServices\UrlMonitorService;
use App\Services\TelegramService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class UrlMonitorServiceTest extends TestCase
{
    use RefreshDatabase;

    protected UrlMonitorService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new UrlMonitorService();
        Mail::fake();
        // Don't call Http::fake() globally, let each test set it up
    }

    public function test_can_add_new_site()
    {
        $site = $this->service->addSite('Test Site', 'https://example.com', 'Website', 'Test notes');

        $this->assertInstanceOf(MonitoredSystem::class, $site);
        $this->assertEquals('Test Site', $site->name);
        $this->assertEquals('https://example.com', $site->url);
        $this->assertEquals('Website', $site->type);
        $this->assertEquals('Test notes', $site->notes);
        $this->assertTrue($site->is_active);
        $this->assertEquals('Up', $site->status);
    }

    public function test_normalizes_url_when_adding_site()
    {
        $site = $this->service->addSite('Test Site', 'example.com/');

        $this->assertEquals('https://example.com', $site->url);
    }

    public function test_monitor_site_returns_online_status_for_successful_response()
    {
        Http::fake([
            '*' => Http::response('OK', 200),
        ]);

        $site = MonitoredSystem::create([
            'name' => 'Test Site Online',
            'url' => 'https://online-example.com',
            'type' => 'Website',
            'status' => 'Up',
            'is_active' => true,
            'is_online' => true,
        ]);

        $result = $this->service->monitorSite($site);

        $this->assertEquals('online', $result['status']);
        $this->assertEquals('Test Site Online', $result['site']);
        $this->assertArrayHasKey('response_time', $result);
        $this->assertEquals(200, $result['status_code']);
    }

    public function test_monitor_site_returns_offline_status_for_failed_response()
    {
        Http::fake([
            '*' => Http::response('Server Error', 500),
        ]);

        $site = MonitoredSystem::create([
            'name' => 'Test Site 500',
            'url' => 'https://example-500.com',
            'type' => 'Website',
            'status' => 'Up',
            'is_active' => true,
            'is_online' => true,
        ]);

        $result = $this->service->monitorSite($site);

        $this->assertEquals('offline', $result['status']);
        $this->assertEquals('Test Site 500', $result['site']);
        $this->assertArrayHasKey('error', $result);
        $this->assertStringContainsString('Server Error (HTTP 500)', $result['error']);
    }

    public function test_monitor_site_handles_connection_timeout()
    {
        Http::fake(function () {
            throw new \Illuminate\Http\Client\ConnectionException('Connection timed out');
        });

        $site = MonitoredSystem::create([
            'name' => 'Test Site',
            'url' => 'https://example.com',
            'type' => 'Website',
            'status' => 'Up',
            'is_active' => true,
            'is_online' => true,
        ]);

        $result = $this->service->monitorSite($site);

        $this->assertEquals('offline', $result['status']);
        $this->assertStringContainsString('Connection timeout', $result['error']);
    }

    public function test_monitor_site_handles_dns_resolution_failure()
    {
        Http::fake(function () {
            throw new \Illuminate\Http\Client\ConnectionException('Could not resolve host: nonexistent.example');
        });

        $site = MonitoredSystem::create([
            'name' => 'Test Site',
            'url' => 'https://nonexistent.example',
            'type' => 'Website',
            'status' => 'Up',
            'is_active' => true,
            'is_online' => true,
        ]);

        $result = $this->service->monitorSite($site);

        $this->assertEquals('offline', $result['status']);
        $this->assertStringContainsString('Could not resolve host', $result['error']);
    }

    public function test_monitor_site_creates_status_log()
    {
        Http::fake([
            'https://example.com' => Http::response('OK', 200),
        ]);

        $site = MonitoredSystem::create([
            'name' => 'Test Site',
            'url' => 'https://example.com',
            'type' => 'Website',
            'status' => 'Up',
            'is_active' => true,
            'is_online' => true,
        ]);

        $this->service->monitorSite($site);

        $this->assertDatabaseHas('monitored_system_status_logs', [
            'monitored_system_id' => $site->id,
            'status' => 'Up',
            'status_code' => 200,
        ]);
    }

    public function test_monitor_site_updates_uptime_calculation()
    {
        Http::fake([
            'https://example.com' => Http::response('OK', 200),
        ]);

        $site = MonitoredSystem::create([
            'name' => 'Test Site',
            'url' => 'https://example.com',
            'type' => 'Website',
            'status' => 'Up',
            'is_active' => true,
            'is_online' => true,
        ]);

        // Create some historical status logs
        MonitoredSystemStatusLog::create([
            'monitored_system_id' => $site->id,
            'status' => 'Up',
            'checked_at' => now()->subDays(5),
            'response_time' => 100,
            'status_code' => 200,
        ]);

        MonitoredSystemStatusLog::create([
            'monitored_system_id' => $site->id,
            'status' => 'Down',
            'checked_at' => now()->subDays(3),
            'response_time' => null,
            'status_code' => null,
        ]);

        $this->service->monitorSite($site);

        $site->refresh();
        $this->assertNotNull($site->uptime_30d);
        $this->assertTrue($site->uptime_30d > 0 && $site->uptime_30d <= 100);
    }

    public function test_monitor_all_sites_processes_active_websites()
    {
        Http::fake([
            '*' => Http::response('OK', 200),
        ]);

        // Create active and inactive sites
        $activeSite1 = MonitoredSystem::create([
            'name' => 'Active Site 1',
            'url' => 'https://example1.com',
            'type' => 'Website',
            'status' => 'Up',
            'is_active' => true,
            'is_online' => true,
        ]);

        $activeSite2 = MonitoredSystem::create([
            'name' => 'Active Site 2',
            'url' => 'https://example2.com',
            'type' => 'Website',
            'status' => 'Up',
            'is_active' => true,
            'is_online' => true,
        ]);

        $inactiveSite = MonitoredSystem::create([
            'name' => 'Inactive Site',
            'url' => 'https://inactive.com',
            'type' => 'Website',
            'status' => 'Up',
            'is_active' => false,
            'is_online' => true,
        ]);

        $results = $this->service->monitorAllSites();

        $this->assertCount(2, $results);
        $this->assertEquals('Active Site 1', $results[0]['site']);
        $this->assertEquals('Active Site 2', $results[1]['site']);
    }

    public function test_valid_status_codes_are_considered_up()
    {
        $validCodes = [200, 201, 202, 204, 301, 302, 304];

        foreach ($validCodes as $code) {
            $testUrl = "https://example-valid-{$code}.com";
            Http::fake([
                $testUrl => Http::response('Response', $code),
            ]);

            $site = MonitoredSystem::create([
                'name' => "Test Site {$code}",
                'url' => $testUrl,
                'type' => 'Website',
                'status' => 'Up',
                'is_active' => true,
                'is_online' => true,
            ]);

            $result = $this->service->monitorSite($site);

            $this->assertEquals('online', $result['status'], "Status code {$code} should be considered online");
            $this->assertEquals($code, $result['status_code']);
        }
    }

    public function test_invalid_status_codes_are_considered_down()
    {
        $invalidCodes = [400, 404, 500, 503];

        foreach ($invalidCodes as $code) {
            $testUrl = "https://example-invalid-{$code}.com";
            Http::fake([
                $testUrl => Http::response('Error', $code),
            ]);

            $site = MonitoredSystem::create([
                'name' => "Test Site {$code}",
                'url' => $testUrl,
                'type' => 'Website',
                'status' => 'Up',
                'is_active' => true,
                'is_online' => true,
            ]);

            $result = $this->service->monitorSite($site);

            $this->assertEquals('offline', $result['status'], "Status code {$code} should be considered offline");
            $this->assertStringContainsString("HTTP {$code}", $result['error']);
        }
    }

    public function test_response_time_is_measured()
    {
        Http::fake([
            'https://example.com' => Http::response('OK', 200), // Remove delay as it's not supported
        ]);

        $site = MonitoredSystem::create([
            'name' => 'Test Site',
            'url' => 'https://example.com',
            'type' => 'Website',
            'status' => 'Up',
            'is_active' => true,
            'is_online' => true,
        ]);

        $result = $this->service->monitorSite($site);

        $this->assertArrayHasKey('response_time', $result);
        $this->assertIsFloat($result['response_time']);
        $this->assertGreaterThan(0, $result['response_time']);
    }
}
