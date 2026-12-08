<?php

declare(strict_types=1);

use App\Models\User;
use App\Services\SystemServices\ConfigService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->admin = tap(User::factory()->create())->assignRole('admin');
});

it('toggles an on/off setting', function () {
    ConfigService::set('telegram_disabled', false);

    $this->actingAs($this->admin)->patch(route('settings.toggle-generic', 'telegram_disabled'))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success');

    expect(ConfigService::get('telegram_disabled'))->toBeTrue();
});

it('refuses to toggle settings that are not on/off switches', function (string $field, mixed $value) {
    ConfigService::set($field, $value);

    $this->actingAs($this->admin)->patch(route('settings.toggle-generic', $field))
        ->assertSessionHasErrors('error');

    expect(ConfigService::get($field))->toBe($value);
})->with([
    'timeout' => ['url_monitor_timeout_seconds', 15],
    'thresholds' => ['resource_alert_thresholds', [50, 75, 90]],
]);

it('has Ops Board sounds on by default and switches them off', function () {
    expect(is_feature_enabled('ops_board_sounds'))->toBeTrue();

    $this->actingAs($this->admin)->patch(route('settings.toggle-generic', 'ops_board_sounds'))
        ->assertSessionHasNoErrors();

    expect(is_feature_enabled('ops_board_sounds'))->toBeFalse();
});
