<?php

declare(strict_types=1);

use App\Enums\TelegramAlertType;
use App\Models\AuditLog;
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
            ->where('telegramAlertRoutes', fn ($routes) => collect($routes)->pluck('choices')->flatMap(fn ($choices) => array_values($choices))->every(fn ($choice) => $choice['telegram_config_id'] === null && $choice['is_off'] === false)));
});

it('saves the choices sent and leaves the others alone', function () {
    TelegramAlertRoute::create(['alert_type' => TelegramAlertType::SelfHealth, 'is_off' => true]);

    saveRoutes([
        ['alert_type' => 'daily_digest', 'environment' => 'all', 'telegram_config_id' => $this->reports->id, 'is_off' => false],
        ['alert_type' => 'security_findings', 'environment' => 'all', 'telegram_config_id' => null, 'is_off' => true],
    ])->assertSessionHasNoErrors()->assertSessionHas('success');

    $routes = collect(app(TelegramAlertRouter::class)->all())->keyBy('type');
    expect($routes['daily_digest']['choices']['all'])->toBe(['telegram_config_id' => $this->reports->id, 'is_off' => false])
        ->and($routes['security_findings']['choices']['all']['is_off'])->toBeTrue()
        ->and($routes['self_health']['choices']['all']['is_off'])->toBeTrue();
});

it('goes back to the default', function () {
    saveRoutes([['alert_type' => 'daily_digest', 'environment' => 'all', 'telegram_config_id' => null, 'is_off' => true]]);
    saveRoutes([['alert_type' => 'daily_digest', 'environment' => 'all', 'telegram_config_id' => null, 'is_off' => false]])->assertSessionHasNoErrors();

    expect(TelegramAlertRoute::sole())->is_off->toBeFalse()->telegram_config_id->toBeNull();
});

it('refuses an unknown type, an inactive or unknown channel, and a type sent twice', function () {
    $retired = TelegramConfig::create(['name' => 'Retired', 'bot_token' => '123:abc', 'chat_id' => '-100', 'is_active' => false]);
    $digest = fn (?int $id): array => ['alert_type' => 'daily_digest', 'environment' => 'all', 'telegram_config_id' => $id, 'is_off' => false];

    saveRoutes([['alert_type' => 'weather', 'environment' => 'all', 'telegram_config_id' => null, 'is_off' => false]])->assertSessionHasErrors('routes.0.alert_type');
    saveRoutes([$digest($retired->id)])->assertSessionHasErrors('routes.0.telegram_config_id');
    saveRoutes([$digest(99999)])->assertSessionHasErrors('routes.0.telegram_config_id');
    saveRoutes([$digest(null), $digest(null)])->assertSessionHasErrors();

    expect(TelegramAlertRoute::count())->toBe(0);
});

it('lets only those who may change system settings save them', function () {
    $viewer = tap(User::factory()->create())->assignRole('viewer');

    $this->actingAs($viewer)
        ->patch(route('settings.update-telegram-alert-routes'), ['routes' => [['alert_type' => 'daily_digest', 'environment' => 'all', 'telegram_config_id' => null, 'is_off' => true]]])
        ->assertForbidden();

    expect(TelegramAlertRoute::count())->toBe(0);
});

it('saves a choice for one environment beside the one for all', function () {
    saveRoutes([
        ['alert_type' => 'outages', 'environment' => 'all', 'telegram_config_id' => $this->reports->id, 'is_off' => false],
        ['alert_type' => 'outages', 'environment' => 'Staging', 'telegram_config_id' => null, 'is_off' => true],
    ])->assertSessionHasNoErrors();

    $outages = collect(app(TelegramAlertRouter::class)->all())->firstWhere('type', 'outages');
    expect($outages['choices'])->toBe([
        'all' => ['telegram_config_id' => $this->reports->id, 'is_off' => false],
        'Production' => ['telegram_config_id' => null, 'is_off' => false],
        'Staging' => ['telegram_config_id' => null, 'is_off' => true],
        'Development' => ['telegram_config_id' => null, 'is_off' => false],
    ])->and(AuditLog::where('subject_type', 'TelegramAlertRoute')->pluck('subject_label')->all())->toBe(['Outages', 'Outages (Staging)']);
});

it('refuses an environment for a message about the whole fleet, and an unknown one', function (string $type, string $environment) {
    saveRoutes([['alert_type' => $type, 'environment' => $environment, 'telegram_config_id' => null, 'is_off' => true]])
        ->assertSessionHasErrors('routes.0.environment');

    expect(TelegramAlertRoute::count())->toBe(0);
})->with([['daily_digest', 'Staging'], ['outages', 'Testing']]);
