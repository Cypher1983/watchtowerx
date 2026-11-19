<?php

namespace Tests\Feature;

use App\Models\HealthLog;
use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemStatusLog;
use App\Models\User;
use App\Models\Isp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MonitoredSitesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Create permissions matching the actual policy expectations
        $permissions = [
            'view monitored systems',
            'create monitored systems',
            'update monitored systems',
            'delete monitored systems',
            'toggle monitored systems',
            'export monitored systems',
        ];

        // Migrations already create every permission; firstOrCreate keeps this setup explicit.
        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        // Create roles
        $adminRole = Role::create(['name' => 'admin', 'guard_name' => 'web']);
        $userRole = Role::create(['name' => 'user', 'guard_name' => 'web']);

        // Give admin all permissions
        $adminRole->givePermissionTo($permissions);

        // Give user only view permission
        $userRole->givePermissionTo(['view monitored systems']);

        // Create a test ISP
        $this->testIsp = Isp::factory()->create([
            'name' => 'Test ISP',
            'code' => 'TEST',
            'is_active' => true,
        ]);
    }

    public function test_admin_can_view_monitored_sites_index()
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $response = $this->actingAs($admin)->get('/monitored-sites');

        $response->assertStatus(200);
    }

    public function test_admin_can_create_monitored_site()
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $siteData = [
            'name' => 'Test Site',
            'url' => 'https://example.com',
            'notes' => 'Test site for monitoring',
            'is_active' => true,
            'isp_id' => $this->testIsp->id,
        ];

        $response = $this->actingAs($admin)->post('/monitored-sites', $siteData);

        $response->assertRedirectToRoute('monitored-sites.index');
        $this->assertDatabaseHas('monitored_systems', [
            'name' => 'Test Site',
            'url' => 'https://example.com',
            'type' => 'Website',
            'is_active' => true,
        ]);
    }

    public function test_admin_can_view_monitored_site_details()
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $site = MonitoredSystem::create([
            'name' => 'Test Site',
            'url' => 'https://example.com',
            'type' => 'Website',
            'is_active' => true,
            'status' => 'Up',
            'is_online' => true,
        ]);

        $response = $this->actingAs($admin)->get("/monitored-sites/{$site->id}");

        $response->assertStatus(200);
    }

    public function test_admin_can_update_monitored_site()
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $site = MonitoredSystem::create([
            'name' => 'Original Site',
            'url' => 'https://original.com',
            'type' => 'Website',
            'is_active' => true,
            'status' => 'Up',
            'is_online' => true,
        ]);

        $updateData = [
            'name' => 'Updated Site',
            'url' => 'https://93.184.216.35', // Make sure URL is unique
            'notes' => 'Updated notes',
            'is_active' => '0', // Try string '0' for boolean false
            'isp_id' => $this->testIsp->id,
        ];

        $response = $this->actingAs($admin)->patch(route('monitored-sites.update', $site), $updateData);

        $response->assertRedirectToRoute('monitored-sites.index');

        $this->assertDatabaseHas('monitored_systems', [
            'id' => $site->id,
            'name' => 'Updated Site',
            'url' => 'https://93.184.216.35',
            'is_active' => 0, // Database stores as 0/1, not boolean
        ]);
    }

    public function test_admin_can_delete_monitored_site()
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $site = MonitoredSystem::create([
            'name' => 'Test Site',
            'url' => 'https://example.com',
            'type' => 'Website',
            'is_active' => true,
            'status' => 'Up',
            'is_online' => true,
        ]);

        $response = $this->actingAs($admin)->delete("/monitored-sites/{$site->id}");

        $response->assertRedirectToRoute('monitored-sites.index');
        $this->assertSoftDeleted('monitored_systems', ['id' => $site->id]);
    }

    public function test_force_delete_is_refused_when_site_has_history()
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $site = MonitoredSystem::factory()->create(['isp_id' => $this->testIsp->id]);
        MonitoredSystemStatusLog::factory()->count(3)->create(['monitored_system_id' => $site->id]);
        HealthLog::factory()->create(['monitored_system_id' => $site->id]);
        $site->delete();

        $response = $this->actingAs($admin)
            ->from('/monitored-sites')
            ->delete("/monitored-sites/{$site->id}/force-delete");

        $response->assertRedirect('/monitored-sites');
        $response->assertSessionHasErrors('force_delete');
        $this->assertSoftDeleted('monitored_systems', ['id' => $site->id]);
        $this->assertDatabaseCount('monitored_system_status_logs', 3);
        $this->assertDatabaseCount('health_logs', 1);
    }

    public function test_update_rejects_private_url_when_http_checks_are_enabled()
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $site = MonitoredSystem::factory()->create(['isp_id' => $this->testIsp->id, 'url' => 'https://93.184.216.34']);

        $payload = [
            'name' => $site->name,
            'url' => 'http://169.254.169.254/latest/meta-data',
            'isp_id' => $this->testIsp->id,
            'http_checks_enabled' => true,
        ];

        $this->actingAs($admin)->patch("/monitored-sites/{$site->id}", $payload)
            ->assertSessionHasErrors('url');
        $this->assertDatabaseHas('monitored_systems', ['id' => $site->id, 'url' => 'https://93.184.216.34']);

        // Beacon-only systems are never probed, so internal hostnames are allowed.
        $this->actingAs($admin)->patch("/monitored-sites/{$site->id}", [
            'url' => 'http://10.20.30.40',
            'http_checks_enabled' => false,
            'enable_cron_monitoring' => false,
            'enable_beaconx_monitoring' => true,
        ] + $payload)->assertSessionHasNoErrors();
    }

    public function test_force_delete_succeeds_when_site_has_no_history()
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $site = MonitoredSystem::factory()->create(['isp_id' => $this->testIsp->id]);
        $site->delete();

        $response = $this->actingAs($admin)->delete("/monitored-sites/{$site->id}/force-delete");

        $response->assertRedirectToRoute('monitored-sites.index');
        $this->assertDatabaseMissing('monitored_systems', ['id' => $site->id]);
    }

    public function test_admin_can_toggle_site_active_status()
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $site = MonitoredSystem::create([
            'name' => 'Test Site',
            'url' => 'https://example.com',
            'type' => 'Website',
            'is_active' => true,
            'status' => 'Up',
            'is_online' => true,
        ]);

        $response = $this->actingAs($admin)->patch("/monitored-sites/{$site->id}/toggle-active");

        $response->assertRedirect();
        $this->assertDatabaseHas('monitored_systems', [
            'id' => $site->id,
            'is_active' => 0, // Database stores as 0/1, not boolean
        ]);
    }

    public function test_user_can_view_monitored_sites_but_cannot_create()
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        // Can view index
        $response = $this->actingAs($user)->get('/monitored-sites');
        $response->assertStatus(200);

        // Cannot access create form
        $response = $this->actingAs($user)->get('/monitored-sites/create');
        $response->assertStatus(403);
    }

    public function test_monitored_site_validation_rules()
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        // Test required name
        $response = $this->actingAs($admin)->post('/monitored-sites', [
            'url' => 'https://example.com',
        ]);
        $response->assertSessionHasErrors(['name']);

        // Test required URL
        $response = $this->actingAs($admin)->post('/monitored-sites', [
            'name' => 'Test Site',
        ]);
        $response->assertSessionHasErrors(['url']);

        // Test invalid URL format
        $response = $this->actingAs($admin)->post('/monitored-sites', [
            'name' => 'Test Site',
            'url' => 'not-a-valid-url',
        ]);
        $response->assertSessionHasErrors(['url']);

        // Test duplicate URL
        MonitoredSystem::create([
            'name' => 'Existing Site',
            'url' => 'https://existing.com',
            'type' => 'Website',
            'is_active' => true,
            'status' => 'Up',
            'is_online' => true,
        ]);

        $response = $this->actingAs($admin)->post('/monitored-sites', [
            'name' => 'Duplicate Site',
            'url' => 'https://existing.com',
        ]);
        $response->assertSessionHasErrors(['url']);
    }

    public function test_monitored_sites_search_functionality()
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        // Create test sites
        MonitoredSystem::create([
            'name' => 'Google',
            'url' => 'https://google.com',
            'type' => 'Website',
            'is_active' => true,
            'status' => 'Up',
            'is_online' => true,
        ]);

        MonitoredSystem::create([
            'name' => 'GitHub',
            'url' => 'https://github.com',
            'type' => 'Website',
            'is_active' => true,
            'status' => 'Up',
            'is_online' => true,
        ]);

        $response = $this->actingAs($admin)->get('/monitored-sites?search=Google');
        $response->assertStatus(200);
    }

    public function test_export_monitored_sites_to_csv()
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        MonitoredSystem::create([
            'name' => 'Test Site',
            'url' => 'https://example.com',
            'type' => 'Website',
            'is_active' => true,
            'status' => 'Up',
            'is_online' => true,
        ]);

        $response = $this->actingAs($admin)->get('/monitored-sites/export/csv');

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
    }

    public function test_guest_cannot_access_monitored_sites()
    {
        // Guest should get redirected to login
        $response = $this->get('/monitored-sites');
        $response->assertRedirect('/login');
    }
}
