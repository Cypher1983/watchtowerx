<?php

namespace Tests\Unit\Policies;

use App\Models\MonitoredSystem;
use App\Models\User;
use App\Policies\MonitoredSystemPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MonitoredSystemPolicyTest extends TestCase
{
    use RefreshDatabase;

    protected MonitoredSystemPolicy $policy;

    protected function setUp(): void
    {
        parent::setUp();

        $this->policy = new MonitoredSystemPolicy();

        // Create permissions
        $permissions = [
            'view monitored systems',
            'manage monitored systems'
        ];

        foreach ($permissions as $permission) {
            Permission::create(['name' => $permission, 'guard_name' => 'web']);
        }

        // Create roles
        $adminRole = Role::create(['name' => 'admin', 'guard_name' => 'web']);
        $userRole = Role::create(['name' => 'user', 'guard_name' => 'web']);

        // Give admin all permissions
        $adminRole->givePermissionTo($permissions);

        // Give user only view permission
        $userRole->givePermissionTo(['view monitored systems']);
    }

    public function test_admin_can_view_any_monitored_systems()
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $this->assertTrue($this->policy->viewAny($admin));
    }

    public function test_user_with_permission_can_view_any_monitored_systems()
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        $this->assertTrue($this->policy->viewAny($user));
    }

    public function test_user_without_permission_cannot_view_any_monitored_systems()
    {
        $user = User::factory()->create();
        // No role assigned

        $this->assertFalse($this->policy->viewAny($user));
    }

    public function test_admin_can_view_specific_monitored_system()
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $system = MonitoredSystem::create([
            'name' => 'Test System',
            'url' => 'https://example.com',
            'type' => 'Website',
            'status' => 'Up',
            'is_active' => true,
            'isp_id' => \App\Models\Isp::factory()->create()->id,
        ]);

        $this->assertTrue($this->policy->view($admin, $system));
    }

    public function test_admin_can_create_monitored_systems()
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $this->assertTrue($this->policy->create($admin));
    }

    public function test_user_without_create_permission_cannot_create_monitored_systems()
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        $this->assertFalse($this->policy->create($user));
    }

    public function test_admin_can_update_monitored_systems()
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $system = MonitoredSystem::create([
            'name' => 'Test System',
            'url' => 'https://example.com',
            'type' => 'Website',
            'status' => 'Up',
            'is_active' => true,
            'isp_id' => \App\Models\Isp::factory()->create()->id,
        ]);

        $this->assertTrue($this->policy->update($admin, $system));
    }

    public function test_user_without_edit_permission_cannot_update_monitored_systems()
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        $system = MonitoredSystem::create([
            'name' => 'Test System',
            'url' => 'https://example.com',
            'type' => 'Website',
            'status' => 'Up',
            'is_active' => true,
            'isp_id' => \App\Models\Isp::factory()->create()->id,
        ]);

        $this->assertFalse($this->policy->update($user, $system));
    }

    public function test_admin_can_delete_monitored_systems()
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $system = MonitoredSystem::create([
            'name' => 'Test System',
            'url' => 'https://example.com',
            'type' => 'Website',
            'status' => 'Up',
            'is_active' => true,
            'isp_id' => \App\Models\Isp::factory()->create()->id,
        ]);

        $this->assertTrue($this->policy->delete($admin, $system));
    }

    public function test_user_without_delete_permission_cannot_delete_monitored_systems()
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        $system = MonitoredSystem::create([
            'name' => 'Test System',
            'url' => 'https://example.com',
            'type' => 'Website',
            'status' => 'Up',
            'is_active' => true,
            'isp_id' => \App\Models\Isp::factory()->create()->id,
        ]);

        $this->assertFalse($this->policy->delete($user, $system));
    }

    public function test_admin_can_toggle_active_status()
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $system = MonitoredSystem::create([
            'name' => 'Test System',
            'url' => 'https://example.com',
            'type' => 'Website',
            'status' => 'Up',
            'is_active' => true,
            'isp_id' => \App\Models\Isp::factory()->create()->id,
        ]);

        $this->assertTrue($this->policy->toggleActive($admin, $system));
    }

    public function test_user_without_edit_permission_cannot_toggle_active_status()
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        $system = MonitoredSystem::create([
            'name' => 'Test System',
            'url' => 'https://example.com',
            'type' => 'Website',
            'status' => 'Up',
            'is_active' => true,
            'isp_id' => \App\Models\Isp::factory()->create()->id,
        ]);

        $this->assertFalse($this->policy->toggleActive($user, $system));
    }
}
