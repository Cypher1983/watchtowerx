<?php

declare(strict_types=1);

use App\Models\Alert;
use App\Models\AlertContact;
use App\Models\EmailMailbox;
use App\Models\EmailProcessing;
use App\Models\EmailRoutingRule;
use App\Models\Error;
use App\Models\Isp;
use App\Models\MonitoredSystem;
use App\Models\Role;
use App\Models\ScheduledTask;
use App\Models\Server;
use App\Models\TelegramActivity;
use App\Models\TelegramConfig;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);

    $this->usersByRole = collect(['viewer', 'manager', 'admin'])
        ->mapWithKeys(fn (string $role) => [$role => tap(User::factory()->create())->assignRole($role)]);
});

/**
 * Expected record-level abilities per default role: [viewer, manager, admin].
 * The policies only look at the permission (not the record), so an unsaved
 * instance is enough to route the check to the right policy.
 */
dataset('record abilities', [
    'view monitored system' => ['view', MonitoredSystem::class, [true, true, true]],
    'update monitored system' => ['update', MonitoredSystem::class, [false, true, true]],
    'delete monitored system' => ['delete', MonitoredSystem::class, [false, true, true]],
    'restore monitored system' => ['restore', MonitoredSystem::class, [false, true, true]],
    'force delete monitored system' => ['forceDelete', MonitoredSystem::class, [false, false, true]],
    'toggle monitored system' => ['toggleActive', MonitoredSystem::class, [false, true, true]],
    'regenerate beacon token' => ['regenerateApiToken', MonitoredSystem::class, [false, true, true]],

    'view isp' => ['view', Isp::class, [true, true, true]],
    'update isp' => ['update', Isp::class, [false, true, true]],
    'delete isp' => ['delete', Isp::class, [false, true, true]],
    'restore isp' => ['restore', Isp::class, [false, true, true]],
    'toggle isp' => ['toggleActive', Isp::class, [false, true, true]],

    'view server' => ['view', Server::class, [true, true, true]],
    'update server' => ['update', Server::class, [false, true, true]],
    'delete server' => ['delete', Server::class, [false, true, true]],
    'restore server' => ['restore', Server::class, [false, true, true]],

    'view error' => ['view', Error::class, [true, true, true]],
    'update error' => ['update', Error::class, [false, true, true]],
    'delete error' => ['delete', Error::class, [false, true, true]],

    'view alert' => ['view', Alert::class, [true, true, true]],
    'update alert' => ['update', Alert::class, [false, true, true]],
    'acknowledge alert' => ['acknowledge', Alert::class, [false, true, true]],
    'delete alert' => ['delete', Alert::class, [false, true, true]],

    'update alert contact' => ['update', AlertContact::class, [false, false, true]],
    'toggle alert contact' => ['toggleActive', AlertContact::class, [false, false, true]],
    'delete alert contact' => ['delete', AlertContact::class, [false, false, true]],

    'view scheduled task' => ['view', ScheduledTask::class, [true, true, true]],
    'update scheduled task' => ['update', ScheduledTask::class, [false, true, true]],
    'delete scheduled task' => ['delete', ScheduledTask::class, [false, true, true]],
    'toggle scheduled task' => ['toggleEnabled', ScheduledTask::class, [false, true, true]],
    'execute scheduled task' => ['execute', ScheduledTask::class, [false, true, true]],

    'view telegram activity' => ['view', TelegramActivity::class, [true, true, true]],
    'resend telegram activity' => ['resend', TelegramActivity::class, [false, true, true]],
    'view telegram setting' => ['view', TelegramConfig::class, [true, true, true]],
    'update telegram setting' => ['update', TelegramConfig::class, [false, true, true]],
    'delete telegram setting' => ['delete', TelegramConfig::class, [false, true, true]],
    'toggle telegram setting' => ['toggleActive', TelegramConfig::class, [false, true, true]],

    'view email processing' => ['view', EmailProcessing::class, [true, true, true]],
    'view email mailbox' => ['view', EmailMailbox::class, [false, false, true]],
    'update email mailbox' => ['update', EmailMailbox::class, [false, false, true]],
    'delete email mailbox' => ['delete', EmailMailbox::class, [false, false, true]],
    'view routing rule' => ['view', EmailRoutingRule::class, [false, false, true]],
    'update routing rule' => ['update', EmailRoutingRule::class, [false, false, true]],
    'delete routing rule' => ['delete', EmailRoutingRule::class, [false, false, true]],

    'view role' => ['view', Role::class, [false, false, true]],
    'update role' => ['update', Role::class, [false, false, true]],
    'manage role permissions' => ['managePermissions', Role::class, [false, false, true]],
]);

it('resolves each record-level ability for every default role', function (string $ability, string $model, array $expected) {
    foreach (['viewer', 'manager', 'admin'] as $index => $role) {
        expect($this->usersByRole[$role]->can($ability, new $model))
            ->toBe($expected[$index], "{$role} → {$ability} ".class_basename($model));
    }
})->with('record abilities');
