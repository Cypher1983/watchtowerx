<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Foundation\Testing\WithFaker;

abstract class TestCase extends BaseTestCase
{
    use WithFaker;

    protected function setUp(): void
    {
        parent::setUp();
        
        // Disable specific middleware that can interfere with testing
        $this->withoutMiddleware([
            \App\Http\Middleware\EnsureAdminAccess::class,
            \App\Http\Middleware\SetTimezone::class,
            \App\Http\Middleware\SharePermissions::class,
        ]);
        
        // Set up default app configuration for testing
        config(['app.key' => 'base64:' . base64_encode(random_bytes(32))]);
        
        // Configure session for testing
        config(['session.driver' => 'array']);
        
        // Don't disable exception handling by default - tests need proper HTTP responses
        // Only disable when debugging specific issues
    }
    
    /**
     * Create permissions and roles for tests that need them
     */
    protected function seedPermissions(): void
    {
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);
    }
}
