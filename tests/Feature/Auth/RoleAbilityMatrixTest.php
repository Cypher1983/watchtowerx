<?php

declare(strict_types=1);

use App\Models\Alert;
use App\Models\AlertContact;
use App\Models\EmailMailbox;
use App\Models\EmailProcessing;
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
});

/**
 * Expected class-level abilities per default role: [viewer, manager, admin].
 */
dataset('class abilities', [
    'view monitored systems' => ['viewAny', MonitoredSystem::class, [true, true, true]],
    'create monitored systems' => ['create', MonitoredSystem::class, [false, true, true]],
    'export monitored systems' => ['export', MonitoredSystem::class, [true, true, true]],
    'view isps' => ['viewAny', Isp::class, [true, true, true]],
    'create isps' => ['create', Isp::class, [false, true, true]],
    'view servers' => ['viewAny', Server::class, [true, true, true]],
    'create servers' => ['create', Server::class, [false, true, true]],
    'view errors' => ['viewAny', Error::class, [true, true, true]],
    'view alerts' => ['viewAny', Alert::class, [true, true, true]],
    'create alerts' => ['create', Alert::class, [false, true, true]],
    'view alert contacts' => ['viewAny', AlertContact::class, [true, true, true]],
    'manage alert contacts' => ['create', AlertContact::class, [false, false, true]],
    'view scheduled tasks' => ['viewAny', ScheduledTask::class, [true, true, true]],
    'create scheduled tasks' => ['create', ScheduledTask::class, [false, true, true]],
    'view telegram activity' => ['viewAny', TelegramActivity::class, [true, true, true]],
    'view telegram settings' => ['viewAny', TelegramConfig::class, [true, true, true]],
    'create telegram settings' => ['create', TelegramConfig::class, [false, true, true]],
    'view email processing' => ['viewAny', EmailProcessing::class, [true, true, true]],
    'view email mailboxes' => ['viewAny', EmailMailbox::class, [false, false, true]],
    'create email mailboxes' => ['create', EmailMailbox::class, [false, false, true]],
    'view users' => ['viewAny', User::class, [false, false, true]],
    'create users' => ['create', User::class, [false, false, true]],
    'export users' => ['export', User::class, [false, false, true]],
    'view roles' => ['viewAny', Role::class, [false, false, true]],
    'export roles' => ['export', Role::class, [false, false, true]],
]);

it('resolves each class-level ability for every default role without errors', function (string $ability, string $model, array $expected) {
    foreach (['viewer', 'manager', 'admin'] as $index => $role) {
        $user = tap(User::factory()->create())->assignRole($role);

        expect($user->can($ability, $model))
            ->toBe($expected[$index], "{$role} → {$ability} ".class_basename($model));
    }
})->with('class abilities');

it('resolves the system gates for every default role', function () {
    $expected = [
        'view-dashboard' => [true, true, true],
        'view-system-settings' => [true, true, true],
        'update-system-settings' => [false, false, true],
    ];

    foreach ($expected as $gate => $byRole) {
        foreach (['viewer', 'manager', 'admin'] as $index => $role) {
            $user = tap(User::factory()->create())->assignRole($role);

            expect($user->can($gate))->toBe($byRole[$index], "{$role} → {$gate}");
        }
    }
});
