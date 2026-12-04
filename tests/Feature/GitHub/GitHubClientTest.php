<?php

declare(strict_types=1);

use App\Services\GitHub\GitHubClient;
use App\Services\GitHub\GitHubResponse;
use App\Services\SystemServices\ConfigService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

const GITHUB_TOKEN_URL = 'api.github.com/app/installations/58213307/access_tokens';

beforeEach(function () {
    ['private' => $pem, 'public' => $this->publicKey] = github_test_key();

    ConfigService::set('github_integration', true);
    ConfigService::set('github_app_id', 104729);
    ConfigService::set('github_installation_id', 58213307);
    ConfigService::set('github_private_key', $pem);

    $this->client = fn () => app(GitHubClient::class);
    $this->token = Http::response(['token' => 'ghs_TOKEN', 'expires_at' => now()->addHour()->toIso8601String()], 201);
});

it('signs an app JWT, exchanges it for an installation token and calls GitHub with that token', function () {
    Http::fake([
        GITHUB_TOKEN_URL => $this->token,
        'api.github.com/orgs/example-org/repos*' => Http::response([['id' => 1, 'name' => 'payments-api']]),
    ]);

    $response = ($this->client)()->get('/orgs/example-org/repos');

    expect($response->ok)->toBeTrue()
        ->and($response->body[0]['name'])->toBe('payments-api');

    Http::assertSent(function (Request $request) {
        if (! str_contains($request->url(), 'access_tokens')) {
            return false;
        }

        [$header, $payload, $signature] = explode('.', substr($request->header('Authorization')[0], 7));
        $decode = fn (string $part) => base64_decode(strtr($part, '-_', '+/'));
        $claims = json_decode($decode($payload), true);

        return json_decode($decode($header), true) === ['alg' => 'RS256', 'typ' => 'JWT']
            && $claims['iss'] === '104729'
            && $claims['exp'] - $claims['iat'] <= 600
            && openssl_verify("{$header}.{$payload}", $decode($signature), $this->publicKey, OPENSSL_ALGO_SHA256) === 1;
    });
    Http::assertSent(fn (Request $request) => str_contains($request->url(), '/orgs/example-org/repos')
        && $request->header('Authorization')[0] === 'Bearer ghs_TOKEN'
        && $request->header('X-GitHub-Api-Version')[0] === '2022-11-28');
});

it('reuses the installation token and caches it encrypted', function () {
    Http::fake([GITHUB_TOKEN_URL => $this->token, 'api.github.com/*' => Http::response([])]);

    ($this->client)()->get('/orgs/example-org/repos');
    ($this->client)()->get('/orgs/example-org/repos', ['page' => 2]);

    Http::assertSentCount(3);
    expect(Cache::get('github:installation_token:104729:58213307'))->toBeString()->not->toContain('ghs_TOKEN');
});

it('fetches a new token once when GitHub rejects the cached one', function () {
    Http::fake([
        GITHUB_TOKEN_URL => Http::sequence()->push(['token' => 'ghs_OLD'], 201)->push(['token' => 'ghs_NEW'], 201),
        'api.github.com/orgs/*' => Http::sequence()->push(['message' => 'Bad credentials'], 401)->push([['id' => 1]]),
    ]);

    $response = ($this->client)()->get('/orgs/example-org/repos');

    expect($response->ok)->toBeTrue();
    Http::assertSent(fn (Request $request) => str_contains($request->url(), '/orgs/') && $request->header('Authorization')[0] === 'Bearer ghs_NEW');
});

it('sends the last ETag and reports unchanged data on a 304', function () {
    Http::fake([
        GITHUB_TOKEN_URL => $this->token,
        'api.github.com/orgs/*' => Http::sequence()
            ->push([['id' => 1]], 200, ['ETag' => 'W/"abc"'])
            ->push('', 304),
    ]);

    ($this->client)()->get('/orgs/example-org/repos');
    $second = ($this->client)()->get('/orgs/example-org/repos');

    expect($second->ok)->toBeTrue()->and($second->notModified)->toBeTrue();
    Http::assertSent(fn (Request $request) => $request->hasHeader('If-None-Match', 'W/"abc"'));
});

it('follows pages until a short one', function () {
    Http::fake([
        GITHUB_TOKEN_URL => $this->token,
        'api.github.com/orgs/example-org/repos?per_page=100&page=1' => Http::response(array_fill(0, 100, ['id' => 1])),
        'api.github.com/orgs/example-org/repos?per_page=100&page=2' => Http::response([['id' => 2]]),
    ]);

    $response = ($this->client)()->paginate('/orgs/example-org/repos');

    expect($response->ok)->toBeTrue()->and($response->body)->toHaveCount(101);
});

it('reads items out of an object response', function () {
    Http::fake([
        GITHUB_TOKEN_URL => $this->token,
        'api.github.com/repos/*' => Http::response(['total_count' => 1, 'workflow_runs' => [['id' => 7]]]),
    ]);

    $response = ($this->client)()->paginate('/repos/example-org/payments-api/actions/runs', [], 'workflow_runs');

    expect($response->body)->toBe([['id' => 7]]);
});

it('stops calling GitHub until the reset time once the limit is reached', function () {
    $reset = now()->addMinutes(8)->startOfMinute();
    Http::fake([
        GITHUB_TOKEN_URL => $this->token,
        'api.github.com/orgs/*' => Http::response(['message' => 'API rate limit exceeded'], 403, [
            'X-RateLimit-Remaining' => '0',
            'X-RateLimit-Limit' => '5000',
            'X-RateLimit-Reset' => (string) $reset->timestamp,
        ]),
    ]);

    $first = ($this->client)()->get('/orgs/example-org/repos');
    $second = ($this->client)()->get('/orgs/example-org/repos');

    expect($first->isRateLimited())->toBeTrue()
        ->and($first->rateLimitedUntil->timestamp)->toBe($reset->timestamp)
        ->and($second->isRateLimited())->toBeTrue();
    Http::assertSentCount(2);
});

it('waits as long as GitHub asks after a secondary limit', function () {
    Http::fake([
        GITHUB_TOKEN_URL => $this->token,
        'api.github.com/orgs/*' => Http::response(['message' => 'secondary rate limit'], 429, ['Retry-After' => '120']),
    ]);

    $response = ($this->client)()->get('/orgs/example-org/repos');

    expect($response->rateLimitedUntil->diffInSeconds(now(), true))->toBeGreaterThan(110);
});

it('remembers the requests left this hour', function () {
    Http::fake([
        GITHUB_TOKEN_URL => $this->token,
        'api.github.com/*' => Http::response([], 200, [
            'X-RateLimit-Remaining' => '4812',
            'X-RateLimit-Limit' => '5000',
            'X-RateLimit-Reset' => (string) now()->addMinutes(40)->timestamp,
        ]),
    ]);

    ($this->client)()->get('/orgs/example-org/repos');

    expect(($this->client)()->rateLimit())->toMatchArray(['remaining' => 4812, 'limit' => 5000]);
});

it('treats a missing permission as forbidden rather than rate limited', function () {
    Http::fake([
        GITHUB_TOKEN_URL => $this->token,
        'api.github.com/*' => Http::response(['message' => 'Resource not accessible by integration'], 403),
    ]);

    $response = ($this->client)()->get('/repos/example-org/payments-api/code-scanning/alerts');

    expect($response->isForbidden())->toBeTrue()
        ->and($response->isRateLimited())->toBeFalse()
        ->and($response->error)->toBe('Resource not accessible by integration');
});

it('reports GitHub as unreachable instead of throwing', function () {
    Http::fake([GITHUB_TOKEN_URL => $this->token, 'api.github.com/*' => fn () => throw new ConnectionException('timed out')]);

    $response = ($this->client)()->get('/orgs/example-org/repos');

    expect($response->ok)->toBeFalse()->and($response->error)->toBe('GitHub could not be reached.');
});

it('makes no calls until the app is configured', function () {
    ConfigService::set('github_private_key', null);
    Http::fake();

    expect(($this->client)()->isConfigured())->toBeFalse()
        ->and(($this->client)()->get('/orgs/example-org/repos')->error)->toBe('GitHub is not configured.');
    Http::assertNothingSent();
});

it('reports the permissions the installation grants, read with the token', function () {
    Http::fake([GITHUB_TOKEN_URL => Http::response(['token' => 'ghs_TOKEN', 'permissions' => ['metadata' => 'read', 'actions' => 'read']], 201)]);

    expect(($this->client)()->permissions())->toBe(['metadata' => 'read', 'actions' => 'read'])
        ->and(($this->client)()->permissions())->toBe(['metadata' => 'read', 'actions' => 'read']);
    Http::assertSentCount(1);
});

it('reports why the permissions could not be read', function () {
    Http::fake([GITHUB_TOKEN_URL => Http::response(['message' => 'Integration not found'], 404)]);

    expect(($this->client)()->permissions())->toBeInstanceOf(GitHubResponse::class);
});

it('is enabled only while syncing is on', function () {
    expect(($this->client)()->isEnabled())->toBeTrue();

    ConfigService::set('github_integration', false);

    expect(($this->client)()->isEnabled())->toBeFalse();
});
