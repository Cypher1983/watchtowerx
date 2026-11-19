<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->admin = tap(User::factory()->create(['password' => Hash::make('old-password-123')]))->assignRole('admin');
});

it('generates a strong random password when none is given', function () {
    $this->artisan('admin:reset-password', ['--email' => $this->admin->email])->assertSuccessful();

    $hash = $this->admin->fresh()->password;
    expect(Hash::check('admin123', $hash))->toBeFalse()
        ->and(Hash::check('old-password-123', $hash))->toBeFalse();
});

it('sets the given password when it is long enough', function () {
    $this->artisan('admin:reset-password', ['--email' => $this->admin->email, '--password' => 'a-long-enough-pass'])->assertSuccessful();

    expect(Hash::check('a-long-enough-pass', $this->admin->fresh()->password))->toBeTrue();
});

it('refuses a short password and leaves the old one', function () {
    $this->artisan('admin:reset-password', ['--email' => $this->admin->email, '--password' => 'admin123'])->assertFailed();

    expect(Hash::check('old-password-123', $this->admin->fresh()->password))->toBeTrue();
});

it('asks which admin to reset when there is more than one', function () {
    tap(User::factory()->create())->assignRole('admin');

    $this->artisan('admin:reset-password')->assertFailed();

    expect(Hash::check('old-password-123', $this->admin->fresh()->password))->toBeTrue();
});

it('does not reset a non-admin account by email', function () {
    $user = User::factory()->create(['password' => Hash::make('user-password-123')]);

    $this->artisan('admin:reset-password', ['--email' => $user->email])->assertFailed();

    expect(Hash::check('user-password-123', $user->fresh()->password))->toBeTrue();
});
