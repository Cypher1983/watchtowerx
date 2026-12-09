<?php

declare(strict_types=1);

use App\Models\EnvironmentAlertPolicy;
use App\Models\MonitoredSystem;
use App\Models\User;
use App\Services\MonitoredSystemServices\AlertPolicy;
use App\Services\SystemServices\ConfigService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->admin = tap(User::factory()->create())->assignRole('admin');
    AlertPolicy::clearCache();
});

it('shows each environment\'s channels in Settings', function () {
    $this->actingAs($this->admin)->get(route('settings.index'))
        ->assertInertia(fn (Assert $page) => $page->where('environmentAlertPolicies', [
            ['environment' => 'Production', 'telegram' => true, 'email' => true, 'sound' => true],
            ['environment' => 'Staging', 'telegram' => false, 'email' => true, 'sound' => false],
            ['environment' => 'Development', 'telegram' => false, 'email' => true, 'sound' => false],
        ]));
});

it('switches an environment\'s channels and alerts by them at once', function () {
    ConfigService::set('send_monitored_site_notifications', true);
    $staging = MonitoredSystem::factory()->create(['env_type' => 'Staging']);
    expect(app(AlertPolicy::class)->telegram($staging))->toBeFalse();

    $this->actingAs($this->admin)
        ->patch(route('settings.update-environment-alert-policy', 'Staging'), ['telegram' => true, 'email' => true, 'sound' => false])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success');

    expect(EnvironmentAlertPolicy::where('environment', 'Staging')->sole()->telegram)->toBeTrue()
        ->and(app(AlertPolicy::class)->telegram($staging))->toBeTrue();
});

it('refuses an unknown environment or a missing channel', function () {
    $this->actingAs($this->admin)
        ->patch('/settings/environment-alerts/Testing', ['telegram' => true, 'email' => true, 'sound' => true])
        ->assertNotFound();

    $this->actingAs($this->admin)
        ->patch(route('settings.update-environment-alert-policy', 'Staging'), ['telegram' => true])
        ->assertSessionHasErrors(['email', 'sound']);
});

it('lets only those who may change system settings switch them', function () {
    $viewer = tap(User::factory()->create())->assignRole('viewer');

    $this->actingAs($viewer)
        ->patch(route('settings.update-environment-alert-policy', 'Production'), ['telegram' => false, 'email' => false, 'sound' => false])
        ->assertForbidden();

    AlertPolicy::clearCache();
    expect(app(AlertPolicy::class)->all()[0])->toMatchArray(['environment' => 'Production', 'telegram' => true]);
});
