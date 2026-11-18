<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

it('requires the export permission, not just view, to export as csv', function (string $route, string $view, string $export) {
    $user = User::factory()->create();
    $user->givePermissionTo($view);

    $this->actingAs($user)->get(route($route))->assertForbidden();

    $user->givePermissionTo($export);

    $this->actingAs($user)->get(route($route))->assertOk();
})->with([
    'users' => ['users.export', 'view users', 'export users'],
    'roles' => ['roles.export', 'view roles', 'export roles'],
]);
