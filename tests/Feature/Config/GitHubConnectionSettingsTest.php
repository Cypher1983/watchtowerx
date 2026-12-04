<?php

declare(strict_types=1);

use App\Models\Config;
use App\Models\User;
use App\Services\SystemServices\ConfigService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->admin = tap(User::factory()->create())->assignRole('admin');

    $this->pem = github_test_key()['private'];
    $this->keyFile = fn (?string $contents = null) => UploadedFile::fake()->createWithContent('watchtowerx.private-key.pem', $contents ?? $this->pem);

    $this->save = fn (array $fields = []) => $this->actingAs($this->admin)->post(route('settings.update-github'), [
        '_method' => 'patch',
        'github_organisation' => 'example-org',
        'github_app_id' => 104729,
        'github_installation_id' => 58213307,
        ...$fields,
    ]);
});

it('saves the app details and the uploaded private key', function () {
    ($this->save)(['github_private_key' => ($this->keyFile)()])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success');

    expect(app_config('github_organisation'))->toBe('example-org')
        ->and(app_config('github_app_id'))->toBe(104729)
        ->and(app_config('github_installation_id'))->toBe(58213307)
        ->and(app_config('github_private_key_set'))->toBeTrue()
        ->and(app_config('github_private_key_uploaded_at'))->not->toBeNull()
        ->and(ConfigService::githubPrivateKey())->toBe(trim($this->pem));
});

it('stores the key encrypted and keeps it out of the cache, page props and serialized configs', function () {
    ($this->save)(['github_private_key' => ($this->keyFile)()]);
    ConfigService::all();

    expect(Config::query()->toBase()->value('github_private_key'))->not->toContain('PRIVATE KEY')
        ->and(serialize(Cache::get('app_config')))->not->toContain('PRIVATE KEY')
        ->and(json_encode(Config::getInstance()))->not->toContain('PRIVATE KEY');

    $this->actingAs($this->admin)->get(route('settings.index'))
        ->assertOk()
        ->assertDontSee('PRIVATE KEY', false);
});

it('keeps the saved key when no file is chosen', function () {
    ($this->save)(['github_private_key' => ($this->keyFile)()]);

    ($this->save)(['github_organisation' => 'other-org'])->assertSessionHasNoErrors();

    expect(app_config('github_organisation'))->toBe('other-org')
        ->and(ConfigService::githubPrivateKey())->toBe(trim($this->pem));
});

it('removes the key when asked', function () {
    ($this->save)(['github_private_key' => ($this->keyFile)()]);

    ($this->save)(['clear_github_private_key' => true])->assertSessionHasNoErrors();

    expect(ConfigService::githubPrivateKey())->toBeNull()
        ->and(app_config('github_private_key_set'))->toBeFalse()
        ->and(app_config('github_private_key_uploaded_at'))->toBeNull();
});

it('rejects a file that is not a private key', function () {
    ($this->save)(['github_private_key' => ($this->keyFile)('not a key')])
        ->assertSessionHasErrors('github_private_key');

    expect(ConfigService::githubPrivateKey())->toBeNull();
});

it('rejects an organisation name GitHub would not accept', function (string $organisation) {
    ($this->save)(['github_organisation' => $organisation])->assertSessionHasErrors('github_organisation');
})->with([
    'space' => ['example org'],
    'leading hyphen' => ['-example'],
    'double hyphen' => ['example--org'],
    'too long' => [str_repeat('a', 40)],
]);

it('turns syncing on and off', function () {
    expect(is_feature_enabled('github_integration'))->toBeFalse();

    $this->actingAs($this->admin)->patch(route('settings.toggle-generic', 'github_integration'))
        ->assertSessionHasNoErrors();

    expect(is_feature_enabled('github_integration'))->toBeTrue();
});

it('tests the connection and reports the repository count and requests left', function () {
    ($this->save)(['github_private_key' => ($this->keyFile)()]);
    Http::fake([
        'api.github.com/app/installations/58213307/access_tokens' => Http::response(['token' => 'ghs_TOKEN', 'permissions' => ['metadata' => 'read', 'actions' => 'read']], 201),
        'api.github.com/installation/repositories*' => Http::response(['total_count' => 8, 'repositories' => []], 200, [
            'X-RateLimit-Remaining' => '4812',
            'X-RateLimit-Limit' => '5000',
            'X-RateLimit-Reset' => (string) now()->addMinutes(40)->timestamp,
        ]),
    ]);

    $this->actingAs($this->admin)->postJson(route('settings.test-github'))
        ->assertOk()
        ->assertJson([
            'ok' => true,
            'repositories' => 8,
            'permissions' => ['metadata' => 'read', 'actions' => 'read'],
            'rate_limit' => ['remaining' => 4812, 'limit' => 5000],
        ]);

    expect(app_config('github_permissions'))->toEqual(['metadata' => 'read', 'actions' => 'read']);
});

it('explains why the connection test failed', function () {
    ($this->save)(['github_private_key' => ($this->keyFile)()]);
    Http::fake(['api.github.com/*' => Http::response(['message' => 'Integration not found'], 404)]);

    $this->actingAs($this->admin)->postJson(route('settings.test-github'))
        ->assertStatus(422)
        ->assertJson(['ok' => false, 'message' => 'GitHub refused the app\'s credentials. Check the App ID, installation ID and private key.']);
});

it('asks for the app details before testing', function () {
    Http::fake();

    $this->actingAs($this->admin)->postJson(route('settings.test-github'))
        ->assertStatus(422)
        ->assertJson(['message' => 'Enter the App ID, installation ID and private key first.']);

    Http::assertNothingSent();
});

it('lets only users who may change settings save or test the connection', function () {
    $viewer = tap(User::factory()->create())->assignRole('viewer');

    $this->actingAs($viewer)->post(route('settings.update-github'), [
        '_method' => 'patch',
        'github_organisation' => 'example-org',
        'github_private_key' => ($this->keyFile)(),
    ])->assertForbidden();

    $this->actingAs($viewer)->postJson(route('settings.test-github'))->assertForbidden();

    expect(ConfigService::githubPrivateKey())->toBeNull();
});
