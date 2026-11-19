<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create(['email' => 'me@example.com']);
});

it('refuses a new profile email without the current password', function (string $route, array $password) {
    $this->actingAs($this->user)
        ->patch($route, ['name' => 'Me', 'email' => 'attacker@example.com', ...$password])
        ->assertSessionHasErrors('current_password');

    expect($this->user->fresh()->email)->toBe('me@example.com');
})->with([
    'profile, missing' => ['/profile', []],
    'profile, wrong' => ['/profile', ['current_password' => 'not-my-password']],
    'my-profile, missing' => ['/my-profile', []],
]);

it('lets the name change without a password', function () {
    $this->actingAs($this->user)
        ->patch('/profile', ['name' => 'New Name', 'email' => 'me@example.com'])
        ->assertSessionHasNoErrors();

    expect($this->user->fresh()->name)->toBe('New Name');
});

describe('user management', function () {
    beforeEach(function () {
        $this->seed(RolePermissionSeeder::class);
        $this->user->assignRole('admin');
    });

    it('needs your current password to change your own email or password', function (array $change) {
        $this->actingAs($this->user)
            ->patch(route('users.update', $this->user), ['name' => 'Me', 'email' => 'me@example.com', ...$change])
            ->assertSessionHasErrors('current_password');

        $fresh = $this->user->fresh();
        expect($fresh->email)->toBe('me@example.com')
            ->and(Hash::check('password', $fresh->password))->toBeTrue();
    })->with([
        'email' => [['email' => 'attacker@example.com']],
        'password' => [['password' => 'new-password-123', 'password_confirmation' => 'new-password-123']],
    ]);

    it('accepts your own change with the current password', function () {
        $this->actingAs($this->user)
            ->patch(route('users.update', $this->user), [
                'name' => 'Me',
                'email' => 'new-me@example.com',
                'current_password' => 'password',
            ])
            ->assertSessionHasNoErrors();

        expect($this->user->fresh()->email)->toBe('new-me@example.com');
    });

    it('does not ask an admin for their password to edit someone else', function () {
        $other = User::factory()->create();

        $this->actingAs($this->user)
            ->patch(route('users.update', $other), ['name' => 'Other', 'email' => 'other-new@example.com'])
            ->assertSessionHasNoErrors();

        expect($other->fresh()->email)->toBe('other-new@example.com');
    });
});
