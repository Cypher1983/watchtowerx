<?php

declare(strict_types=1);

use App\Models\Config;
use App\Models\User;
use App\Services\SystemServices\ConfigService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->admin = tap(User::factory()->create())->assignRole('admin');
    $this->key = 'rsv_SECRET-integration-key';
});

it('saves the Resolv URL and key', function () {
    $this->actingAs($this->admin)->patch(route('settings.update-resolv'), [
        'resolv_base_url' => 'https://resolv.example.com/',
        'resolv_api_key' => $this->key,
    ])->assertSessionHasNoErrors()->assertSessionHas('success');

    expect(app_config('resolv_base_url'))->toBe('https://resolv.example.com')
        ->and(app_config('resolv_api_key_set'))->toBeTrue()
        ->and(ConfigService::resolvApiKey())->toBe($this->key);
});

it('stores the key encrypted', function () {
    ConfigService::set('resolv_api_key', $this->key);

    expect(Config::query()->toBase()->value('resolv_api_key'))->not->toContain('SECRET');
});

it('keeps the key out of the config cache, the shared page props and serialized configs', function () {
    ConfigService::set('resolv_api_key', $this->key);
    ConfigService::all();

    expect(serialize(Cache::get('app_config')))->not->toContain('SECRET')
        ->and(json_encode(Config::getInstance()))->not->toContain('SECRET');

    $this->actingAs($this->admin)->get(route('settings.index'))
        ->assertOk()
        ->assertDontSee('SECRET', false);
});

it('keeps the saved key when the key field is left blank', function () {
    ConfigService::set('resolv_api_key', $this->key);

    $this->actingAs($this->admin)->patch(route('settings.update-resolv'), [
        'resolv_base_url' => 'https://resolv.example.com',
        'resolv_api_key' => '',
    ])->assertSessionHasNoErrors();

    expect(ConfigService::resolvApiKey())->toBe($this->key);
});

it('removes the key when asked', function () {
    ConfigService::set('resolv_api_key', $this->key);

    $this->actingAs($this->admin)->patch(route('settings.update-resolv'), [
        'resolv_base_url' => 'https://resolv.example.com',
        'clear_resolv_api_key' => true,
    ])->assertSessionHasNoErrors();

    expect(ConfigService::resolvApiKey())->toBeNull()
        ->and(app_config('resolv_api_key_set'))->toBeFalse();
});

it('rejects a URL that is not http or https', function (string $url) {
    $this->actingAs($this->admin)->patch(route('settings.update-resolv'), [
        'resolv_base_url' => $url,
    ])->assertSessionHasErrors('resolv_base_url');

    expect(app_config('resolv_base_url'))->toBeNull();
})->with([
    'not a url' => ['resolv'],
    'ftp' => ['ftp://resolv.example.com'],
]);

it('turns the integration on and off', function () {
    expect(is_feature_enabled('resolv_integration'))->toBeFalse();

    $this->actingAs($this->admin)->patch(route('settings.toggle-generic', 'resolv_integration'))
        ->assertSessionHasNoErrors();

    expect(is_feature_enabled('resolv_integration'))->toBeTrue();
});

it('lets only users who may change settings save the connection', function () {
    $viewer = tap(User::factory()->create())->assignRole('viewer');

    $this->actingAs($viewer)->patch(route('settings.update-resolv'), [
        'resolv_base_url' => 'https://resolv.example.com',
        'resolv_api_key' => $this->key,
    ])->assertForbidden();

    expect(ConfigService::resolvApiKey())->toBeNull();
});
