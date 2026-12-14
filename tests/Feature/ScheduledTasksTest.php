<?php

namespace Tests\Feature;

use App\Models\ScheduledTask;
use App\Models\User;
use App\Services\Releases\EndOfLifeSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ScheduledTasksTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Seed permissions and roles
        $this->seedPermissions();

        // Create additional test permissions if needed
        $permissions = [
            'view-scheduled-tasks',
            'create-scheduled-tasks',
            'edit-scheduled-tasks',
            'delete-scheduled-tasks',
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
    }

    public function test_old_tasks_list_url_redirects_to_the_settings_tab()
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $response = $this->actingAs($admin)->get('/scheduled-tasks');

        $response->assertRedirect(route('settings.index', ['tab' => 'scheduled-tasks']));
    }

    public function test_admin_can_create_scheduled_task()
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $taskData = [
            'task_name' => 'Test Task',
            'command' => 'monitor:urls',
            'cron_expression' => '0 0 * * *',
            'is_enabled' => true,
            'options' => ['withoutOverlapping' => true],
        ];

        $response = $this->actingAs($admin)->post('/scheduled-tasks', $taskData);

        $response->assertRedirect(route('settings.index', ['tab' => 'scheduled-tasks']));
        $this->assertDatabaseHas('scheduled_tasks', [
            'task_name' => 'Test Task',
            'command' => 'monitor:urls',
            'cron_expression' => '0 0 * * *',
            'is_enabled' => true,
        ]);
    }

    public function test_old_task_details_url_redirects_to_the_settings_tab()
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $task = ScheduledTask::create([
            'task_name' => 'Test Task',
            'command' => 'monitor:urls',
            'cron_expression' => '0 0 * * *',
            'is_enabled' => true,
        ]);

        $response = $this->actingAs($admin)->get("/scheduled-tasks/{$task->id}");

        $response->assertRedirect(route('settings.index', ['tab' => 'scheduled-tasks']));
    }

    public function test_admin_can_update_scheduled_task()
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $task = ScheduledTask::create([
            'task_name' => 'Original Task',
            'command' => 'monitor:urls',
            'cron_expression' => '0 0 * * *',
            'is_enabled' => true,
        ]);

        $updateData = [
            'task_name' => 'Updated Task',
            'command' => 'app:check-heartbeats',
            'cron_expression' => '0 12 * * *',
            'is_enabled' => '0', // Pass as string '0' for boolean false
        ];

        $response = $this->actingAs($admin)->patch("/scheduled-tasks/{$task->id}", $updateData);

        $response->assertRedirect(route('settings.index', ['tab' => 'scheduled-tasks']));
        $this->assertDatabaseHas('scheduled_tasks', [
            'id' => $task->id,
            'task_name' => 'Updated Task',
            'command' => 'app:check-heartbeats',
            'cron_expression' => '0 12 * * *',
            'is_enabled' => 0, // Database stores as 0/1, not boolean
        ]);
    }

    public function test_admin_can_delete_scheduled_task()
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $task = ScheduledTask::create([
            'task_name' => 'Deletable Task',
            'command' => 'monitor:urls',
            'cron_expression' => '0 0 * * *',
            'is_enabled' => true,
        ]);

        $response = $this->actingAs($admin)->delete("/scheduled-tasks/{$task->id}");

        $response->assertRedirect(route('settings.index', ['tab' => 'scheduled-tasks']));
        $this->assertSoftDeleted('scheduled_tasks', ['id' => $task->id]);
    }

    public function test_admin_can_toggle_task_enabled_status()
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $task = ScheduledTask::create([
            'task_name' => 'Toggle Task',
            'command' => 'monitor:urls',
            'cron_expression' => '0 0 * * *',
            'is_enabled' => true,
        ]);

        $response = $this->actingAs($admin)
            ->from(route('settings.index', ['tab' => 'scheduled-tasks']))
            ->patch("/scheduled-tasks/{$task->id}/toggle-enabled");

        $response->assertRedirect(route('settings.index', ['tab' => 'scheduled-tasks']));
        $this->assertDatabaseHas('scheduled_tasks', [
            'id' => $task->id,
            'is_enabled' => 0, // Database stores as 0/1, not boolean
        ]);
    }

    public function test_execute_refuses_command_not_in_allowlist()
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $task = ScheduledTask::create([
            'task_name' => 'Malicious Task',
            'command' => 'tinker --execute="file_put_contents(\'pwned\', 1)"',
            'cron_expression' => '0 0 * * *',
            'is_enabled' => true,
        ]);

        $response = $this->actingAs($admin)->post("/scheduled-tasks/{$task->id}/execute");

        $response->assertRedirect(route('settings.index', ['tab' => 'scheduled-tasks']));
        $response->assertSessionHas('task_success', false);
        $response->assertSessionHas('task_output', 'This command is not allowed to be executed.');
        $this->assertFileDoesNotExist(base_path('pwned'));
    }

    public function test_release_sync_can_be_scheduled_and_run()
    {
        Http::fake(['*' => Http::response([])]);
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $this->actingAs($admin)->post('/scheduled-tasks', [
            'task_name' => 'Release sync',
            'command' => 'releases:sync',
            'cron_expression' => '15 6 * * *',
        ])->assertSessionHasNoErrors();

        $task = ScheduledTask::where('command', 'releases:sync')->where('task_name', 'Release sync')->sole();

        $this->actingAs($admin)->post("/scheduled-tasks/{$task->id}/execute")
            ->assertSessionHas('task_success', true);
        // One request per endoflife.date product, plus BeaconX's GitHub tags
        Http::assertSentCount(count(EndOfLifeSyncService::PRODUCTS) + 1);
    }

    public function test_advisory_sync_can_be_scheduled_and_run()
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $this->actingAs($admin)->post('/scheduled-tasks', [
            'task_name' => 'Advisory sync',
            'command' => 'advisories:sync',
            'cron_expression' => '30 6 * * *',
        ])->assertSessionHasNoErrors();

        $task = ScheduledTask::where('command', 'advisories:sync')->where('task_name', 'Advisory sync')->sole();

        $this->actingAs($admin)->post("/scheduled-tasks/{$task->id}/execute")
            ->assertSessionHas('task_success', true);
    }

    public function test_scheduled_task_validation_rules()
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        // Test required task_name
        $response = $this->actingAs($admin)->post('/scheduled-tasks', [
            'command' => 'monitor:urls',
            'cron_expression' => '0 0 * * *',
        ]);
        $response->assertSessionHasErrors(['task_name']);

        // Test required command
        $response = $this->actingAs($admin)->post('/scheduled-tasks', [
            'task_name' => 'Test Task',
            'cron_expression' => '0 0 * * *',
        ]);
        $response->assertSessionHasErrors(['command']);

        // Test required cron_expression
        $response = $this->actingAs($admin)->post('/scheduled-tasks', [
            'task_name' => 'Test Task',
            'command' => 'monitor:urls',
        ]);
        $response->assertSessionHasErrors(['cron_expression']);
    }

    public function test_store_and_update_reject_commands_not_in_allowlist()
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $response = $this->actingAs($admin)->post('/scheduled-tasks', [
            'task_name' => 'Wipe',
            'command' => 'migrate:fresh --force',
            'cron_expression' => '0 0 * * *',
        ]);
        $response->assertSessionHasErrors(['command']);
        $this->assertDatabaseMissing('scheduled_tasks', ['task_name' => 'Wipe']);

        $task = ScheduledTask::create([
            'task_name' => 'Monitor',
            'command' => 'monitor:urls',
            'cron_expression' => '*/5 * * * *',
            'is_enabled' => true,
        ]);

        $response = $this->actingAs($admin)->patch("/scheduled-tasks/{$task->id}", [
            'task_name' => 'Monitor',
            'command' => 'monitor:urls; rm -rf /',
            'cron_expression' => '*/5 * * * *',
        ]);
        $response->assertSessionHasErrors(['command']);
        $this->assertDatabaseHas('scheduled_tasks', ['id' => $task->id, 'command' => 'monitor:urls']);
    }

    public function test_scheduled_task_with_options()
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $response = $this->actingAs($admin)->post('/scheduled-tasks', [
            'task_name' => 'Task with Options',
            'command' => 'email:monitor-mailboxes',
            'cron_expression' => '*/5 * * * *',
            'is_enabled' => true,
            'options' => ['withoutOverlapping' => true, 'runInBackground' => false, 'appendOutputTo' => 'mailboxes.log'],
        ]);

        $response->assertRedirect(route('settings.index', ['tab' => 'scheduled-tasks']));
        $task = ScheduledTask::where('task_name', 'Task with Options')->sole();
        $this->assertTrue($task->options['withoutOverlapping']);
        $this->assertSame(storage_path('logs/mailboxes.log'), $task->outputLogPath());
    }

    public function test_store_rejects_unknown_options_and_output_paths_outside_storage_logs()
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        foreach ([
            ['options' => ['memory_limit' => '512M']],
            ['options.appendOutputTo' => '../../public/shell.php'],
            ['options.appendOutputTo' => '/var/www/storage/logs/monitor.log'],
        ] as $case) {
            $field = array_key_first($case);
            $options = $field === 'options' ? $case[$field] : ['appendOutputTo' => $case[$field]];

            $this->actingAs($admin)->post('/scheduled-tasks', [
                'task_name' => 'Bad options',
                'command' => 'monitor:urls',
                'cron_expression' => '*/5 * * * *',
                'options' => $options,
            ])->assertSessionHasErrors([$field]);
        }

        $this->assertDatabaseMissing('scheduled_tasks', ['task_name' => 'Bad options']);
    }

    public function test_store_and_update_reject_invalid_cron_expressions()
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $this->actingAs($admin)->post('/scheduled-tasks', [
            'task_name' => 'Bad cron',
            'command' => 'monitor:urls',
            'cron_expression' => 'every five minutes',
        ])->assertSessionHasErrors(['cron_expression']);

        $task = ScheduledTask::create(['task_name' => 'Monitor', 'command' => 'monitor:urls', 'cron_expression' => '*/5 * * * *', 'is_enabled' => true]);

        $this->actingAs($admin)->patch("/scheduled-tasks/{$task->id}", [
            'task_name' => 'Monitor',
            'command' => 'monitor:urls',
            'cron_expression' => '61 * * * *',
        ])->assertSessionHasErrors(['cron_expression']);

        $this->assertDatabaseHas('scheduled_tasks', ['id' => $task->id, 'cron_expression' => '*/5 * * * *']);
    }

    public function test_execute_does_not_send_exception_details_to_the_browser()
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $task = ScheduledTask::create(['task_name' => 'Monitor', 'command' => 'monitor:urls', 'cron_expression' => '*/5 * * * *', 'is_enabled' => true]);

        Artisan::shouldReceive('call')
            ->once()
            ->andThrow(new \RuntimeException('SQLSTATE[HY000] Access denied for user secret@db.internal'));

        $response = $this->actingAs($admin)->post("/scheduled-tasks/{$task->id}/execute");

        $response->assertSessionHas('task_success', false);
        $this->assertStringNotContainsString('secret', session('task_output'));
    }

    public function test_non_admin_cannot_manage_scheduled_tasks()
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        // Cannot view tasks
        $response = $this->actingAs($user)->get('/scheduled-tasks');
        $response->assertStatus(403);

        // Cannot create tasks
        $response = $this->actingAs($user)->post('/scheduled-tasks', [
            'task_name' => 'Test Task',
            'command' => 'monitor:urls',
            'cron_expression' => '0 0 * * *',
        ]);
        $response->assertStatus(403);
    }

    public function test_guest_cannot_access_scheduled_tasks()
    {
        $response = $this->get('/scheduled-tasks');
        $response->assertRedirect('/login');
    }

    public function test_old_edit_form_url_redirects_to_the_settings_tab()
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $task = ScheduledTask::create([
            'task_name' => 'Edit Test Task',
            'command' => 'monitor:urls',
            'cron_expression' => '0 6 * * 1',
            'is_enabled' => false,
            'options' => ['retry_attempts' => 3],
        ]);

        $response = $this->actingAs($admin)->get("/scheduled-tasks/{$task->id}/edit");

        $response->assertRedirect(route('settings.index', ['tab' => 'scheduled-tasks']));
    }

    public function test_old_create_form_url_redirects_to_the_settings_tab()
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $response = $this->actingAs($admin)->get('/scheduled-tasks/create');

        $response->assertRedirect(route('settings.index', ['tab' => 'scheduled-tasks']));
    }

    public function test_settings_task_form_offers_the_allowed_commands()
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $this->actingAs($admin)->get(route('settings.index', ['tab' => 'scheduled-tasks']))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Settings/Hub')
                ->where('allowedCommands', ScheduledTask::ALLOWED_COMMANDS));
    }
}
