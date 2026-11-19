<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        
        // Seed permissions and roles
        $this->seedPermissions();
        
        // Create additional test permissions if needed
        $additionalPermissions = [
            'view-users', 'create-users', 'edit-users', 'delete-users',
            'view-roles', 'create-roles', 'edit-roles', 'delete-roles',
            'view-monitored-systems', 'create-monitored-systems', 'edit-monitored-systems', 'delete-monitored-systems',
            'view-scheduled-tasks', 'create-scheduled-tasks', 'edit-scheduled-tasks', 'delete-scheduled-tasks',
            'view-alerts', 'create-alerts', 'edit-alerts', 'delete-alerts'
        ];
        
        foreach ($additionalPermissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }
        
        // Use existing roles from seeder
        $adminRole = Role::where('name', 'admin')->first();
        $userRole = Role::firstOrCreate(['name' => 'user', 'guard_name' => 'web']);
        
        // Give admin all permissions
        if ($adminRole) {
            $adminRole->givePermissionTo($additionalPermissions);
        }
        
        // Give user basic permissions
        if ($userRole) {
            $userRole->givePermissionTo(['view-monitored-systems', 'view-alerts']);
        }
    }

    public function test_admin_can_view_users_index()
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $response = $this->actingAs($admin)->get('/users');

        $response->assertStatus(200);
    }

    public function test_admin_can_create_user()
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $userData = [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'roles' => ['user'],
        ];

        $response = $this->actingAs($admin)->post('/users', $userData);

        $response->assertRedirect('/users');
        $this->assertDatabaseHas('users', [
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);
    }

    public function test_admin_can_update_user()
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $user = User::factory()->create([
            'name' => 'Original Name',
            'email' => 'original@example.com',
        ]);

        $updateData = [
            'name' => 'Updated Name',
            'email' => 'updated@example.com',
        ];

        $response = $this->actingAs($admin)->patch("/users/{$user->id}", $updateData);

        $response->assertRedirect('/users');
        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'name' => 'Updated Name',
            'email' => 'updated@example.com',
        ]);
    }

    public function test_admin_can_delete_user()
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $user = User::factory()->create();

        $response = $this->actingAs($admin)->delete("/users/{$user->id}");

        $response->assertRedirect('/users');
        $this->assertDatabaseMissing('users', ['id' => $user->id]);
    }

    public function test_admin_can_toggle_user_status()
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $user = User::factory()->create(['is_active' => true]);

        $response = $this->actingAs($admin)->patch("/users/{$user->id}/toggle-status");

        $response->assertRedirect();
        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'is_active' => 0, // Database stores as 0/1, not boolean
        ]);
    }

    public function test_non_admin_cannot_access_user_management()
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        $response = $this->actingAs($user)->get('/users');

        $response->assertStatus(403);
    }

    public function test_user_can_view_own_profile()
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/my-profile');

        $response->assertStatus(200);
    }

    public function test_user_can_update_own_profile()
    {
        $user = User::factory()->create([
            'name' => 'Original Name',
            'email' => 'original@example.com',
        ]);

        $updateData = [
            'name' => 'Updated Name',
            'email' => 'updated@example.com',
            'current_password' => 'password',
        ];

        $response = $this->actingAs($user)->patch('/my-profile', $updateData);

        $response->assertRedirect();
        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'name' => 'Updated Name',
            'email' => 'updated@example.com',
        ]);
    }

    public function test_creating_user_with_roles_requires_manage_user_roles()
    {
        \Illuminate\Support\Facades\Mail::fake();

        $creator = User::factory()->create();
        $creator->givePermissionTo(['view users', 'create users']);

        $this->actingAs($creator)->post('/users', [
            'name' => 'Sneaky Admin',
            'email' => 'sneaky@example.com',
            'roles' => ['admin'],
        ])->assertForbidden();
        $this->assertDatabaseMissing('users', ['email' => 'sneaky@example.com']);

        $this->actingAs($creator)->post('/users', [
            'name' => 'Plain User',
            'email' => 'plain@example.com',
        ])->assertRedirect('/users');
        $this->assertDatabaseHas('users', ['email' => 'plain@example.com']);
    }

    public function test_bulk_action_refuses_targets_the_user_may_not_change()
    {
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole('admin');

        $intruder = User::factory()->create();

        $this->actingAs($intruder)->post('/users/bulk-action', [
            'action' => 'deactivate',
            'user_ids' => [$admin->id],
        ])->assertForbidden();

        $this->actingAs($intruder)->post('/users/bulk-action', [
            'action' => 'delete',
            'user_ids' => [$admin->id],
        ])->assertForbidden();

        $this->assertDatabaseHas('users', ['id' => $admin->id, 'is_active' => true]);
    }
}
