<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use App\Services\Audit\AuditHistoryService;
use App\Services\Audit\AuditLogger;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->admin = tap(User::factory()->create(['name' => 'Ada Admin']))->assignRole('admin');
    $this->role = Role::create(['name' => 'auditor', 'guard_name' => 'web']);
    $this->jane = User::factory()->create(['name' => 'Jane']);
    $this->bob = User::factory()->create(['name' => 'Bob']);
    AuditLog::query()->delete();
    $this->actingAs($this->admin);
    $this->audit = app(AuditLogger::class);
});

it('shows a role its permission changes and who was given or lost it', function () {
    $this->audit->recordList($this->role, 'permissions', ['view sites'], ['view sites', 'view audit log']);
    $this->audit->recordList($this->jane, 'roles', ['viewer'], ['auditor', 'viewer']);
    $this->audit->recordList($this->bob, 'roles', ['auditor'], []);
    // A user whose roles changed without touching this role is left out.
    $this->audit->recordList($this->bob, 'roles', [], ['viewer']);
    // So is a user who kept the role while other roles changed.
    $this->audit->recordList($this->jane, 'roles', ['auditor', 'viewer'], ['auditor']);

    $history = app(AuditHistoryService::class)->forRole($this->role);

    expect(array_map(fn ($e) => [$e['subject_type'], $e['subject_label'], $e['role_change']], $history))->toBe([
        ['User', 'Bob', 'revoked'],
        ['User', 'Jane', 'granted'],
        ['Role', 'auditor', null],
    ]);
});

it('shows a user their own changes, newest first', function () {
    $this->audit->recordList($this->jane, 'roles', [], ['viewer']);
    $this->jane->update(['name' => 'Jane Doe']);
    $this->audit->recordList($this->bob, 'roles', [], ['viewer']);

    $history = app(AuditHistoryService::class)->forUser($this->jane->fresh());

    expect(array_column($history, 'event'))->toBe(['updated', 'updated'])
        ->and(array_keys($history[0]['changes']))->toBe(['name'])
        ->and(array_keys($history[1]['changes']))->toBe(['roles']);
});

it('keeps to the latest entries', function () {
    foreach (range(1, AuditHistoryService::LIMIT + 3) as $i) {
        $this->audit->recordList($this->role, 'permissions', [], ["permission {$i}"]);
    }

    expect(app(AuditHistoryService::class)->forRole($this->role))->toHaveCount(AuditHistoryService::LIMIT);
});

it('gives the role and user pages a history for those who may read the audit log', function () {
    $this->audit->recordList($this->jane, 'roles', [], ['auditor']);

    $this->get(route('roles.show', $this->role))
        ->assertInertia(fn (Assert $page) => $page->has('history', 1)->where('history.0.role_change', 'granted'));
    $this->get(route('users.show', $this->jane))
        ->assertInertia(fn (Assert $page) => $page->has('history', 1));
});

it('gives no history to those who may not read the audit log', function () {
    // May open users, not the audit log.
    $reader = tap(User::factory()->create())->givePermissionTo('view users');
    expect($reader->can('view-audit-log'))->toBeFalse();
    $this->actingAs($reader);

    $this->get(route('users.show', $this->jane))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('history', null)->missing('history.0'));
});

it('filters the audit log to one record', function () {
    $this->audit->recordList($this->jane, 'roles', [], ['auditor']);
    $this->audit->recordList($this->bob, 'roles', [], ['auditor']);

    $this->get(route('audit-log.index', ['type' => 'User', 'subject' => $this->jane->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('entries.data', 1)
            ->where('entries.data.0.subject_label', 'Jane')
            ->where('filters.subject', (string) $this->jane->id));
});
