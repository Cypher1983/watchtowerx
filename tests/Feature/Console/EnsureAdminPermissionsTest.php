<?php

declare(strict_types=1);

use App\Enums\Permission as P;
use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

it('creates exactly the enum permissions and grants them to admin', function () {
    Permission::query()->delete();
    Role::create(['name' => 'admin', 'guard_name' => 'web']);

    $this->artisan('admin:ensure-permissions')->assertSuccessful();

    expect(Permission::pluck('name')->sort()->values()->all())->toBe(collect(P::values())->sort()->values()->all())
        ->and(Role::findByName('admin')->permissions)->toHaveCount(count(P::cases()));
});
