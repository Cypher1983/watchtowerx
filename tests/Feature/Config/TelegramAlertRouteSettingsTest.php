<?php

declare(strict_types=1);

use App\Enums\TelegramAlertType;
use App\Models\TelegramAlertRoute;
use App\Models\TelegramConfig;
use App\Models\User;
use App\Services\TelegramAlertRouter;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->admin = tap(User::factory()->create())->assignRole('admin');
    $this->reports = TelegramConfig::create(['name' => 'Reports', 'bot_token' => '123:abc', 'chat_id' => '-100', 'is_active' => true]);
});

/** @param  list<array<string, mixed>>  $routes */
function saveRoutes(array $routes): TestResponse
{
    return test()->actingAs(test()->admin)->patch(route('settings.update-telegram-alert-routes'), ['routes' => $routes]);
}

it('shows every type with its choice, on the default to start', function () {
    $this->actingAs($this->admin)->get(route('settings.index', ['tab' => 'telegram']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('telegramAlertRoutes', count(TelegramAlertType::cases()))
            ->where('telegramAlertRoutes', fn ($routes) => collect($routes)->every(fn ($route) => $route['telegram_config_id'] === null && $route['is_off'] === false)));
});

it('saves the choices sent and leaves the others alone', function () {
    TelegramAlertRoute::create(['alert_type' => TelegramAlertType::SelfHealth, 'is_off' => true]);

    saveRoutes([
        ['alert_type' => 'daily_digest', 'telegram_config_id' => $this->reports->id, 'is_off' => false],
        ['alert_type' => 'security_findings', 'telegram_config_id' => null, 'is_off' => true],
    ])->assertSessionHasNoErrors()->assertSessionHas('success');

    $routes = collect(app(TelegramAlertRouter::class)->all())->keyBy('type');
    expect($routes['daily_digest'])->telegram_config_id->toBe($this->reports->id)->is_off->toBeFalse()
        ->and($routes['security_findings']['is_off'])->toBeTrue()
        ->and($routes['self_health']['is_off'])->toBeTrue();
});

it('goes back to the default', function () {
    saveRoutes([['alert_type' => 'daily_digest', 'telegram_config_id' => null, 'is_off' => true]]);
    saveRoutes([['alert_type' => 'daily_digest', 'telegram_config_id' => null, 'is_off' => false]])->assertSessionHasNoErrors();

    expect(TelegramAlertRoute::sole())->is_off->toBeFalse()->telegram_config_id->toBeNull();
});

it('refuses an unknown type, an inactive or unknown channel, and a type sent twice', function () {
    $retired = TelegramConfig::create(['name' => 'Retired', 'bot_token' => '123:abc', 'chat_id' => '-100', 'is_active' => false]);
    $digest = fn (?int $id): array => ['alert_type' => 'daily_digest', 'telegram_config_id' => $id, 'is_off' => false];

    saveRoutes([['alert_type' => 'weather', 'telegram_config_id' => null, 'is_off' => false]])->assertSessionHasErrors('routes.0.alert_type');
    saveRoutes([$digest($retired->id)])->assertSessionHasErrors('routes.0.telegram_config_id');
    saveRoutes([$digest(99999)])->assertSessionHasErrors('routes.0.telegram_config_id');
    saveRoutes([$digest(null), $digest(null)])->assertSessionHasErrors();

    expect(TelegramAlertRoute::count())->toBe(0);
});

it('lets only those who may change system settings save them', function () {
    $viewer = tap(User::factory()->create())->assignRole('viewer');

    $this->actingAs($viewer)
        ->patch(route('settings.update-telegram-alert-routes'), ['routes' => [['alert_type' => 'daily_digest', 'telegram_config_id' => null, 'is_off' => true]]])
        ->assertForbidden();

    expect(TelegramAlertRoute::count())->toBe(0);
});
