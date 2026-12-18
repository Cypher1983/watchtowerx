<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\PersonalAccessToken;

uses(RefreshDatabase::class);

beforeEach(function () {
    Carbon::setTestNow('2026-12-18 10:00:00');
    $this->user = User::factory()->create();
});

it('lists the user\'s own tokens on the profile, without secrets', function () {
    $this->user->createToken('Resolv', ['systems:status']);
    User::factory()->create()->createToken('Someone else', ['*']);

    $this->actingAs($this->user)
        ->get(route('profile.edit'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('apiTokens.tokens', 1)
            ->where('apiTokens.tokens.0.name', 'Resolv')
            ->where('apiTokens.tokens.0.abilities', ['systems:status'])
            ->where('apiTokens.tokens.0.full_access', false)
            ->missing('apiTokens.tokens.0.token')
            ->has('apiTokens.abilities.systems:status')
            ->has('apiTokens.abilities.maintenance:write')
            ->where('apiTokens.new_token', null));
});

it('creates a scoped token that expires, and shows its secret once', function () {
    $response = $this->actingAs($this->user)
        ->post(route('profile.api-tokens.store'), [
            'name' => 'GitLab deploys',
            'abilities' => ['maintenance:write'],
            'expires_in_days' => 30,
        ]);

    $response->assertRedirect()->assertSessionHas('newPersonalApiToken');

    $token = $this->user->tokens()->sole();
    expect($token->name)->toBe('GitLab deploys')
        ->and($token->abilities)->toBe(['maintenance:write'])
        ->and($token->expires_at?->toDateTimeString())->toBe('2027-01-17 10:00:00');

    // The flashed secret is the token's.
    $plain = session('newPersonalApiToken');
    expect(PersonalAccessToken::findToken($plain)?->is($token))->toBeTrue();

    // The next page shows it once; the one after does not.
    $this->get(route('profile.edit'))->assertInertia(fn ($page) => $page->where('apiTokens.new_token', $plain));
    $this->get(route('profile.edit'))->assertInertia(fn ($page) => $page->where('apiTokens.new_token', null));
});

it('creates a token that never expires', function () {
    $this->actingAs($this->user)
        ->post(route('profile.api-tokens.store'), [
            'name' => 'Resolv',
            'abilities' => ['systems:status'],
            'expires_in_days' => null,
        ])
        ->assertSessionHasNoErrors();

    expect($this->user->tokens()->sole()->expires_at)->toBeNull();
});

it('refuses a token without abilities, with an unknown one, or full access', function (array $abilities) {
    $this->actingAs($this->user)
        ->post(route('profile.api-tokens.store'), ['name' => 'x', 'abilities' => $abilities, 'expires_in_days' => 90])
        ->assertSessionHasErrors();

    expect($this->user->tokens()->count())->toBe(0);
})->with([
    'none' => [[]],
    'unknown' => [['sites:delete']],
    'full access' => [['*']],
]);

it('refuses a lifetime that is not offered', function () {
    $this->actingAs($this->user)
        ->post(route('profile.api-tokens.store'), ['name' => 'x', 'abilities' => ['systems:status'], 'expires_in_days' => 7])
        ->assertSessionHasErrors('expires_in_days');
});

it('revokes the user\'s own token', function () {
    $token = $this->user->createToken('Resolv', ['systems:status'])->accessToken;

    $this->actingAs($this->user)
        ->delete(route('profile.api-tokens.destroy', $token->id))
        ->assertRedirect()
        ->assertSessionHas('success');

    expect(PersonalAccessToken::find($token->id))->toBeNull();
});

it('does not revoke someone else\'s token', function () {
    $other = User::factory()->create()->createToken('Theirs', ['systems:status'])->accessToken;

    $this->actingAs($this->user)
        ->delete(route('profile.api-tokens.destroy', $other->id))
        ->assertSessionHas('error');

    expect(PersonalAccessToken::find($other->id))->not->toBeNull();
});

it('records creating and revoking a token in the audit log, never the secret', function () {
    $this->actingAs($this->user)
        ->post(route('profile.api-tokens.store'), ['name' => 'Resolv', 'abilities' => ['systems:status'], 'expires_in_days' => 90]);
    $plain = session('newPersonalApiToken');
    $token = $this->user->tokens()->sole();

    $this->delete(route('profile.api-tokens.destroy', $token->id));

    $logs = AuditLog::query()->where('subject_type', 'PersonalAccessToken')->orderBy('id')->get();
    expect($logs->pluck('event')->all())->toBe(['created', 'deleted'])
        ->and($logs->pluck('subject_label')->unique()->all())->toBe(['Resolv'])
        ->and($logs->first()->changes['abilities']['new'])->toBe('systems:status')
        ->and(json_encode($logs->toArray()))->not->toContain(explode('|', $plain)[1]);
});

it('needs a signed-in user', function () {
    $this->post(route('profile.api-tokens.store'), ['name' => 'x', 'abilities' => ['systems:status']])
        ->assertRedirect(route('login'));
});
