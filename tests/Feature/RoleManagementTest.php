<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class RoleManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Seed permissions and roles
        $this->seedPermissions();

        // Create additional test permissions if needed
        $additionalPermissions = [
            'view-roles',
            'create-roles',
            'edit-roles',
            'delete-roles',
            'view-users',
            'create-users',
            'edit-users',
            'delete-users',
            'view-monitored-systems',
            'create-monitored-systems'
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
            $userRole->givePermissionTo(['view-monitored-systems']);
        }
    }

    public function test_admin_can_view_roles_index()
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $response = $this->actingAs($admin)->get('/roles');

        $response->assertStatus(200);
    }

    public function test_admin_can_create_role()
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $roleData = [
            'name' => 'moderator',
            'permissions' => ['view-users', 'view-monitored-systems'],
        ];

        $response = $this->actingAs($admin)->post('/roles', $roleData);

        $response->assertRedirect('/roles');
        $this->assertDatabaseHas('roles', [
            'name' => 'moderator',
            'guard_name' => 'web',
        ]);

        // Check permissions were assigned
        $role = Role::where('name', 'moderator')->first();
        $this->assertTrue($role->hasPermissionTo('view-users'));
        $this->assertTrue($role->hasPermissionTo('view-monitored-systems'));
    }

    public function test_admin_can_view_role_details()
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $role = Role::create(['name' => 'test-role', 'guard_name' => 'web']);
        $role->givePermissionTo(['view-users']);

        $response = $this->actingAs($admin)->get("/roles/{$role->id}");

        $response->assertStatus(200);
    }

    public function test_admin_can_update_role()
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $role = Role::create(['name' => 'test-role', 'guard_name' => 'web']);
        $role->givePermissionTo(['view-users']);

        $updateData = [
            'name' => 'updated-role',
            'permissions' => ['view-users', 'view-monitored-systems'],
        ];

        $response = $this->actingAs($admin)->patch("/roles/{$role->id}", $updateData);

        $response->assertRedirect('/roles');
        $this->assertDatabaseHas('roles', [
            'id' => $role->id,
            'name' => 'updated-role',
        ]);

        // Check permissions were updated
        $role->refresh();
        $this->assertTrue($role->hasPermissionTo('view-monitored-systems'));
    }

    public function test_admin_can_delete_role()
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $role = Role::create(['name' => 'deletable-role', 'guard_name' => 'web']);

        $response = $this->actingAs($admin)->delete("/roles/{$role->id}");

        $response->assertRedirect('/roles');
        $this->assertSoftDeleted('roles', ['id' => $role->id]);
    }

    public function test_cannot_delete_admin_role()
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $adminRole = Role::where('name', 'admin')->first();

        $response = $this->actingAs($admin)->delete("/roles/{$adminRole->id}");

        $response->assertRedirect();
        $response->assertSessionHasErrors(['delete']);
        $this->assertDatabaseHas('roles', ['id' => $adminRole->id]);
    }

    public function test_cannot_delete_role_assigned_to_users()
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $role = Role::create(['name' => 'assigned-role', 'guard_name' => 'web']);
        $user = User::factory()->create();
        $user->assignRole($role);

        $response = $this->actingAs($admin)->delete("/roles/{$role->id}");

        $response->assertRedirect();
        $response->assertSessionHasErrors(['delete']);
        $this->assertDatabaseHas('roles', ['id' => $role->id]);
    }

    public function test_role_validation_rules()
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        // Test required name
        $response = $this->actingAs($admin)->post('/roles', [
            'permissions' => ['view-users'],
        ]);
        $response->assertSessionHasErrors(['name']);

        // Test duplicate name
        $response = $this->actingAs($admin)->post('/roles', [
            'name' => 'admin', // Already exists
            'permissions' => ['view-users'],
        ]);
        $response->assertSessionHasErrors(['name']);
    }

    public function test_bulk_delete_roles()
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $role1 = Role::create(['name' => 'deletable-1', 'guard_name' => 'web']);
        $role2 = Role::create(['name' => 'deletable-2', 'guard_name' => 'web']);

        $response = $this->actingAs($admin)->post('/roles/bulk-action', [
            'action' => 'delete',
            'role_ids' => [$role1->id, $role2->id],
        ]);

        $response->assertRedirect();
        $this->assertSoftDeleted('roles', ['id' => $role1->id]);
        $this->assertSoftDeleted('roles', ['id' => $role2->id]);
    }

    public function test_role_statistics_endpoint()
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $response = $this->actingAs($admin)->get('/roles/statistics');

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'total_roles',
            'roles_with_users',
            'empty_roles',
            'roles_by_permission_count'
        ]);
    }

    public function test_export_roles_to_csv()
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $response = $this->actingAs($admin)->get('/roles/export/csv');

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
    }

    public function test_role_search_api()
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        Role::create(['name' => 'search-test', 'guard_name' => 'web']);

        $response = $this->actingAs($admin)->get('/roles/search?q=search');

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'data' => [
                '*' => ['id', 'name', 'label']
            ],
            'total'
        ]);
    }

    public function test_non_admin_cannot_manage_roles()
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        // Cannot view roles
        $response = $this->actingAs($user)->get('/roles');
        $response->assertStatus(403);

        // Cannot create roles
        $response = $this->actingAs($user)->post('/roles', [
            'name' => 'test-role',
        ]);
        $response->assertStatus(403);
    }

    public function test_guest_cannot_access_roles()
    {
        $response = $this->get('/roles');
        $response->assertRedirect('/login');
    }

    public function test_updating_role_permissions_requires_manage_role_permissions()
    {
        $editor = User::factory()->create();
        $editor->givePermissionTo(['view roles', 'update roles']);

        $role = Role::create(['name' => 'support', 'guard_name' => 'web']);
        $role->givePermissionTo(['view-users']);

        // Renaming while sending the unchanged permission set is fine.
        $this->actingAs($editor)
            ->patch("/roles/{$role->id}", ['name' => 'support-desk', 'permissions' => ['view-users']])
            ->assertRedirect('/roles');
        $this->assertDatabaseHas('roles', ['id' => $role->id, 'name' => 'support-desk']);

        // Granting anything new is refused on both endpoints.
        $this->actingAs($editor)
            ->patch("/roles/{$role->id}", ['name' => 'support-desk', 'permissions' => ['view-users', 'execute scheduled tasks']])
            ->assertForbidden();
        $this->actingAs($editor)
            ->patch("/roles/{$role->id}/permissions", ['permissions' => ['execute scheduled tasks']])
            ->assertForbidden();
        $this->assertFalse($role->fresh()->hasPermissionTo('execute scheduled tasks'));

        // A role permission manager may change only permissions they hold.
        $editor->givePermissionTo(['manage role permissions', 'view-users', 'execute scheduled tasks']);

        $this->actingAs($editor)
            ->patch("/roles/{$role->id}/permissions", ['permissions' => ['execute scheduled tasks']])
            ->assertRedirect();
        $this->assertTrue($role->fresh()->hasPermissionTo('execute scheduled tasks'));
    }

    public function test_creating_role_with_permissions_requires_manage_role_permissions()
    {
        $creator = User::factory()->create();
        $creator->givePermissionTo(['view roles', 'create roles']);

        $this->actingAs($creator)
            ->post('/roles', ['name' => 'escalated', 'permissions' => ['execute scheduled tasks']])
            ->assertForbidden();
        $this->assertDatabaseMissing('roles', ['name' => 'escalated']);

        $this->actingAs($creator)
            ->post('/roles', ['name' => 'empty-role', 'permissions' => []])
            ->assertRedirect('/roles');
        $this->assertDatabaseHas('roles', ['name' => 'empty-role']);
    }
}
