<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Models\MonitoredSystem;
use App\Models\Role;
use App\Models\Server;
use App\Models\TelegramConfig;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\SystemServices\ConfigService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->admin = tap(User::factory()->create(['name' => 'Ada Admin']))->assignRole('admin');
    // Rows written while seeding and creating the admin above are not under test.
    AuditLog::query()->delete();
});

it('records what a signed-in person changes, old and new', function () {
    $site = MonitoredSystem::factory()->create(['name' => 'Portal', 'notes' => 'old note']);
    $this->actingAs($this->admin);

    $site->update(['notes' => 'new note']);

    expect(AuditLog::sole())
        ->user_id->toBe($this->admin->id)
        ->user_name->toBe('Ada Admin')
        ->event->toBe('updated')
        ->subject_type->toBe('MonitoredSystem')
        ->subject_id->toBe($site->id)
        ->subject_label->toBe('Portal')
        ->changes->toEqual(['notes' => ['old' => 'old note', 'new' => 'new note']]);
});

it('leaves out the monitor\'s own updates and state columns', function () {
    $site = MonitoredSystem::factory()->create(['is_online' => true]);

    // The monitor runs without a signed-in person.
    $site->update(['is_online' => false, 'status' => 'Down', 'notes' => 'changed by a job']);
    expect(AuditLog::count())->toBe(0);

    // A person's save that only touches monitoring state records nothing either.
    $this->actingAs($this->admin);
    $site->update(['last_checked_at' => now(), 'consecutive_failures' => 3]);
    expect(AuditLog::count())->toBe(0);
});

it('never stores a secret, only that it changed', function () {
    $channel = TelegramConfig::create(['name' => 'Ops', 'bot_token' => '123:old', 'chat_id' => '-100', 'is_active' => true]);
    $this->actingAs($this->admin);

    $channel->update(['bot_token' => '456:new', 'chat_id' => '-200']);

    expect(AuditLog::sole()->changes)->toEqual([
        'bot_token' => ['old' => AuditLogger::REDACTED, 'new' => AuditLogger::REDACTED],
        'chat_id' => ['old' => '-100', 'new' => '-200'],
    ]);
});

it('records creating, deleting, restoring and force deleting', function () {
    $this->actingAs($this->admin);

    $server = Server::factory()->create(['name' => 'web-01']);
    $server->delete();
    $server->restore();
    $server->forceDelete();

    expect(AuditLog::orderBy('id')->pluck('event')->all())->toBe(['created', 'deleted', 'restored', 'force deleted'])
        ->and(AuditLog::where('subject_type', 'Server')->distinct()->pluck('subject_label')->all())->toBe(['web-01']);
});

it('records a settings change made through ConfigService', function () {
    $this->actingAs($this->admin);

    ConfigService::set('send_monitored_site_email', false);

    expect(AuditLog::sole())
        ->subject_type->toBe('Config')
        ->changes->toHaveKey('send_monitored_site_email');
});

it('records the net change to a role\'s permissions', function () {
    $role = Role::findByName('viewer');
    $before = $role->permissions->pluck('name')->sort()->values()->all();
    $after = [...array_slice($before, 1), 'view audit log'];

    $this->actingAs($this->admin)
        ->patch(route('roles.update-permissions', $role->id), ['permissions' => $after])
        ->assertSessionHasNoErrors();

    $entry = AuditLog::where('subject_type', 'Role')->sole();
    expect($entry->subject_label)->toBe('viewer')
        ->and($entry->changes['permissions']['old'])->toBe($before)
        ->and($entry->changes['permissions']['new'])->toBe(collect($after)->sort()->values()->all());
});

it('records a user\'s roles changing, and nothing when they stay the same', function () {
    $user = tap(User::factory()->create(['name' => 'Ben']))->assignRole('viewer');
    AuditLog::query()->delete();

    $this->actingAs($this->admin)->patch(route('users.update-roles', $user->id), ['roles' => ['viewer']]);
    expect(AuditLog::count())->toBe(0);

    $this->actingAs($this->admin)->patch(route('users.update-roles', $user->id), ['roles' => ['manager']]);

    expect(AuditLog::sole())
        ->subject_label->toBe('Ben')
        ->changes->toEqual(['roles' => ['old' => ['viewer'], 'new' => ['manager']]]);
});

it('shows the log to those with the permission, filtered', function () {
    $this->actingAs($this->admin);
    MonitoredSystem::factory()->create(['name' => 'Portal', 'isp_id' => null]);
    Server::factory()->create(['name' => 'web-01']);

    $this->get(route('audit-log.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('AuditLog/Index')
            ->has('entries.data', 2)
            ->where('types', ['MonitoredSystem', 'Server'])
            ->where('people.0.name', 'Ada Admin'));

    $this->get(route('audit-log.index', ['type' => 'Server']))
        ->assertInertia(fn (Assert $page) => $page->has('entries.data', 1)->where('entries.data.0.subject_label', 'web-01'));

    $this->get(route('audit-log.index', ['q' => 'Port']))
        ->assertInertia(fn (Assert $page) => $page->has('entries.data', 1)->where('entries.data.0.subject_label', 'Portal'));
});

it('keeps the log from those without the permission', function () {
    $viewer = tap(User::factory()->create())->assignRole('viewer');

    $this->actingAs($viewer)->get(route('audit-log.index'))->assertForbidden();
    expect($viewer->can('view-audit-log'))->toBeFalse()
        ->and($this->admin->can('view-audit-log'))->toBeTrue();
});
