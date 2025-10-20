<?php

namespace Tests\Unit;

use App\Models\MonitoredSystem;
use App\Services\UrlMonitorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class UrlMonitorServiceSimpleTest extends TestCase
{
    use RefreshDatabase;

    public function test_service_correctly_identifies_status_codes()
    {
        $service = new UrlMonitorService();
        
        // Test 200 response 
        Http::fake([
            'https://test200.com' => Http::response('OK', 200)
        ]);
        
        $site200 = MonitoredSystem::create([
            'name' => 'Site 200',
            'url' => 'https://test200.com',
            'type' => 'Website',
            'status' => 'Up',
            'is_active' => true,
            'is_online' => true,
        ]);
        
        $result200 = $service->monitorSite($site200);
        $this->assertEquals('online', $result200['status']);
        $this->assertEquals(200, $result200['status_code']);
        
        // Test 500 response with fresh fake
        Http::fake([
            'https://test500.com' => Http::response('Server Error', 500)
        ]);
        
        $site500 = MonitoredSystem::create([
            'name' => 'Site 500',
            'url' => 'https://test500.com',
            'type' => 'Website',
            'status' => 'Up',
            'is_active' => true,
            'is_online' => true,
        ]);
        
        $result500 = $service->monitorSite($site500);        
        $this->assertEquals('offline', $result500['status'], 'HTTP 500 should return offline status');
        $this->assertArrayHasKey('error', $result500);
    }
}