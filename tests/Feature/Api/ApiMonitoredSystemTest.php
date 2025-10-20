<?php

namespace Tests\Feature\Api;

use App\Models\MonitoredSystem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ApiMonitoredSystemTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        
        // Seed permissions and roles
        $this->seedPermissions();
        
        // Create additional test permissions if needed
        $permissions = [
            'view monitored systems', 'manage monitored systems'
        ];
        
        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }
        
        // Use existing roles from seeder
        $adminRole = Role::where('name', 'admin')->first();
        $userRole = Role::firstOrCreate(['name' => 'user', 'guard_name' => 'web']);
        
        // Give admin all permissions
        if ($adminRole) {
            $adminRole->givePermissionTo($permissions);
        }
        
        // Give user only view permission
        if ($userRole) {
            $userRole->givePermissionTo(['view monitored systems']);
        }
    }

    public function test_health_endpoint_returns_ok()
    {
        $response = $this->getJson('/api/health');

        $response->assertStatus(200)
                ->assertJson([
                    'status' => 'ok'
                ])
                ->assertJsonStructure([
                    'status',
                    'timestamp'
                ]);
    }

    public function test_authenticated_user_can_get_user_info()
    {
        $user = User::factory()->create();
        $user->assignRole('admin');
        
        Sanctum::actingAs($user);

        $response = $this->getJson('/api/user');

        $response->assertStatus(200)
                ->assertJson([
                    'success' => true
                ])
                ->assertJsonStructure([
                    'success',
                    'data' => [
                        'user',
                        'permissions',
                        'roles'
                    ]
                ]);
    }

    public function test_unauthenticated_user_cannot_access_protected_routes()
    {
        $response = $this->getJson('/api/user');

        $response->assertStatus(401);
    }

    public function test_admin_can_list_monitored_systems()
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        
        MonitoredSystem::create([
            'name' => 'Test Site',
            'url' => 'https://example.com',
            'type' => 'Website',
            'status' => 'Up',
            'is_active' => true,
        ]);

        Sanctum::actingAs($admin);

        $response = $this->getJson('/api/monitored-systems');

        $response->assertStatus(200)
                ->assertJsonStructure([
                    'data' => [
                        '*' => [
                            'id',
                            'name',
                            'url',
                            'type',
                            'status',
                            'is_active'
                        ]
                    ]
                ]);
    }

    public function test_admin_can_create_monitored_system()
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        
        Sanctum::actingAs($admin);

        $data = [
            'name' => 'API Test Site',
            'url' => 'https://api-test.example.com',
            'type' => 'Website',
            'notes' => 'Created via API',
            'is_active' => true,
        ];

        $response = $this->postJson('/api/monitored-systems', $data);

        $response->assertStatus(201)
                ->assertJson([
                    'success' => true
                ])
                ->assertJsonStructure([
                    'success',
                    'data',
                    'message'
                ]);

        $this->assertDatabaseHas('monitored_systems', [
            'name' => 'API Test Site',
            'url' => 'https://api-test.example.com'
        ]);
    }

    public function test_admin_can_view_monitored_system()
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        
        $system = MonitoredSystem::create([
            'name' => 'Test Site',
            'url' => 'https://example.com',
            'type' => 'Website',
            'status' => 'Up',
            'is_active' => true,
        ]);

        Sanctum::actingAs($admin);

        $response = $this->getJson("/api/monitored-systems/{$system->id}");

        $response->assertStatus(200)
                ->assertJson([
                    'success' => true,
                    'data' => [
                        'id' => $system->id,
                        'name' => 'Test Site',
                        'url' => 'https://example.com'
                    ]
                ]);
    }

    public function test_admin_can_update_monitored_system()
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        
        $system = MonitoredSystem::create([
            'name' => 'Original Name',
            'url' => 'https://original.example.com',
            'type' => 'Website',
            'status' => 'Up',
            'is_active' => true,
        ]);

        Sanctum::actingAs($admin);

        $updateData = [
            'name' => 'Updated Name',
            'url' => 'https://updated.example.com',
            'notes' => 'Updated via API',
            'is_active' => false,
        ];

        $response = $this->putJson("/api/monitored-systems/{$system->id}", $updateData);

        $response->assertStatus(200)
                ->assertJson([
                    'success' => true
                ]);

        $this->assertDatabaseHas('monitored_systems', [
            'id' => $system->id,
            'name' => 'Updated Name',
            'url' => 'https://updated.example.com',
            'is_active' => false
        ]);
    }

    public function test_admin_can_delete_monitored_system()
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        
        $system = MonitoredSystem::create([
            'name' => 'Deletable Site',
            'url' => 'https://deletable.example.com',
            'type' => 'Website',
            'status' => 'Up',
            'is_active' => true,
        ]);

        Sanctum::actingAs($admin);

        $response = $this->deleteJson("/api/monitored-systems/{$system->id}");

        $response->assertStatus(200)
                ->assertJson([
                    'success' => true
                ]);

        $this->assertDatabaseMissing('monitored_systems', [
            'id' => $system->id
        ]);
    }

    public function test_admin_can_toggle_monitored_system_status()
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        
        $system = MonitoredSystem::create([
            'name' => 'Toggle Site',
            'url' => 'https://toggle.example.com',
            'type' => 'Website',
            'status' => 'Up',
            'is_active' => true,
        ]);

        Sanctum::actingAs($admin);

        $response = $this->patchJson("/api/monitored-systems/{$system->id}/toggle-active");

        $response->assertStatus(200)
                ->assertJson([
                    'success' => true,
                    'message' => 'Monitored system status toggled successfully'
                ]);

        $this->assertDatabaseHas('monitored_systems', [
            'id' => $system->id,
            'is_active' => false
        ]);
    }

    public function test_user_can_view_but_not_modify_monitored_systems()
    {
        $user = User::factory()->create();
        $user->assignRole('user');
        
        $system = MonitoredSystem::create([
            'name' => 'Test Site',
            'url' => 'https://example.com',
            'type' => 'Website',
            'status' => 'Up',
            'is_active' => true,
        ]);

        Sanctum::actingAs($user);

        // Can view list
        $response = $this->getJson('/api/monitored-systems');
        $response->assertStatus(200);

        // Can view individual
        $response = $this->getJson("/api/monitored-systems/{$system->id}");
        $response->assertStatus(200);

        // Cannot create
        $response = $this->postJson('/api/monitored-systems', [
            'name' => 'New Site',
            'url' => 'https://new.example.com',
        ]);
        $response->assertStatus(403);

        // Cannot update
        $response = $this->putJson("/api/monitored-systems/{$system->id}", [
            'name' => 'Updated Name',
        ]);
        $response->assertStatus(403);

        // Cannot delete
        $response = $this->deleteJson("/api/monitored-systems/{$system->id}");
        $response->assertStatus(403);
    }

    public function test_api_validation_errors()
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        
        Sanctum::actingAs($admin);

        // Test missing required fields
        $response = $this->postJson('/api/monitored-systems', []);

        $response->assertStatus(422)
                ->assertJsonValidationErrors(['name', 'url']);

        // Test invalid URL
        $response = $this->postJson('/api/monitored-systems', [
            'name' => 'Test Site',
            'url' => 'not-a-valid-url',
        ]);

        $response->assertStatus(422)
                ->assertJsonValidationErrors(['url']);
    }

    public function test_api_returns_404_for_nonexistent_monitored_system()
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        
        Sanctum::actingAs($admin);

        $response = $this->getJson('/api/monitored-systems/99999');

        $response->assertStatus(404);
    }

    public function test_user_can_create_api_tokens()
    {
        $user = User::factory()->create();
        $user->assignRole('user');
        
        Sanctum::actingAs($user);

        $response = $this->postJson('/api/tokens', [
            'name' => 'Test Token'
        ]);

        $response->assertStatus(200)
                ->assertJson([
                    'success' => true,
                    'message' => 'API token created successfully'
                ])
                ->assertJsonStructure([
                    'success',
                    'data' => [
                        'token',
                        'name'
                    ],
                    'message'
                ]);
    }

    public function test_user_can_list_api_tokens()
    {
        $user = User::factory()->create();
        $user->assignRole('user');
        
        // Create a token first
        $user->createToken('Test Token');
        
        Sanctum::actingAs($user);

        $response = $this->getJson('/api/tokens');

        $response->assertStatus(200)
                ->assertJson([
                    'success' => true,
                    'message' => 'API tokens retrieved successfully'
                ]);
    }

    public function test_user_can_delete_api_tokens()
    {
        $user = User::factory()->create();
        $user->assignRole('user');
        
        $token = $user->createToken('Test Token');
        
        Sanctum::actingAs($user);

        $response = $this->deleteJson("/api/tokens/{$token->accessToken->id}");

        $response->assertStatus(200)
                ->assertJson([
                    'success' => true,
                    'message' => 'API token deleted successfully'
                ]);
    }
}