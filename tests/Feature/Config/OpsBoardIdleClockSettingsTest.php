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

it('is off by default and falls back to the default clock', function () {
    expect(app_config('ops_board_idle_minutes'))->toBeNull()
        ->and(app_config('ops_board_idle_url'))->toBe(ConfigService::DEFAULT_OPS_BOARD_IDLE_URL);
});

it('saves the quiet minutes and the clock URL', function () {
    $this->actingAs($this->admin)->patch(route('settings.update-ops-board-idle-clock'), [
        'ops_board_idle_minutes' => 15,
        'ops_board_idle_url' => 'https://clock.example.com/',
    ])->assertSessionHasNoErrors()->assertSessionHas('success');

    expect(app_config('ops_board_idle_minutes'))->toBe(15)
        ->and(app_config('ops_board_idle_url'))->toBe('https://clock.example.com/');
});

it('turns the clock off and back to the default page when the fields are blank', function () {
    ConfigService::set('ops_board_idle_minutes', 15);
    ConfigService::set('ops_board_idle_url', 'https://clock.example.com/');

    $this->actingAs($this->admin)->patch(route('settings.update-ops-board-idle-clock'), [
        'ops_board_idle_minutes' => '',
        'ops_board_idle_url' => '',
    ])->assertSessionHasNoErrors();

    expect(app_config('ops_board_idle_minutes'))->toBeNull()
        ->and(app_config('ops_board_idle_url'))->toBe(ConfigService::DEFAULT_OPS_BOARD_IDLE_URL);
});

it('rejects quiet minutes out of range', function (mixed $minutes) {
    $this->actingAs($this->admin)->patch(route('settings.update-ops-board-idle-clock'), [
        'ops_board_idle_minutes' => $minutes,
    ])->assertSessionHasErrors('ops_board_idle_minutes');

    expect(app_config('ops_board_idle_minutes'))->toBeNull();
})->with([
    'zero' => [0],
    'over a day' => [1441],
    'not a number' => ['soon'],
]);

it('accepts only an https clock URL', function (string $url) {
    $this->actingAs($this->admin)->patch(route('settings.update-ops-board-idle-clock'), [
        'ops_board_idle_minutes' => 10,
        'ops_board_idle_url' => $url,
    ])->assertSessionHasErrors('ops_board_idle_url');

    expect(app_config('ops_board_idle_url'))->toBe(ConfigService::DEFAULT_OPS_BOARD_IDLE_URL);
})->with([
    'http' => ['http://clock.example.com'],
    'javascript' => ['javascript:alert(1)'],
    'not a url' => ['clock'],
]);

it('lets only users who may change settings save the clock', function () {
    $viewer = tap(User::factory()->create())->assignRole('viewer');

    $this->actingAs($viewer)->patch(route('settings.update-ops-board-idle-clock'), [
        'ops_board_idle_minutes' => 15,
    ])->assertForbidden();

    expect(app_config('ops_board_idle_minutes'))->toBeNull();
});
