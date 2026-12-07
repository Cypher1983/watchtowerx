<?php

declare(strict_types=1);

namespace App\Services\GitHub;

use App\Services\SystemServices\ConfigService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Reads the organisation through a private, read-only GitHub App.
 *
 * Auth: a short-lived JWT signed with the app's private key is exchanged for an
 * installation token, which is cached (encrypted) until shortly before it
 * expires. Requests send the last ETag, so unchanged data comes back as a 304
 * that doesn't count against the rate limit; once the limit is reached, calls
 * stop until GitHub's own reset time. Every call returns a GitHubResponse; none throws.
 */
class GitHubClient
{
    private const BASE_URL = 'https://api.github.com';

    private const API_VERSION = '2022-11-28';

    private const USER_AGENT = 'WatchTowerX';

    private const TIMEOUT_SECONDS = 10;

    /**
     * Includes the TLS handshake, which can take over 3s where PHP's OpenSSL
     * is slow to load its CA bundle (seen on Windows with OpenSSL 3.0).
     */
    private const CONNECT_TIMEOUT_SECONDS = 8;

    private const RETRY_TIMES = 2;

    private const RETRY_SLEEP_MS = 500;

    /** GitHub allows at most 10 minutes; backdated to absorb clock drift. */
    private const JWT_LIFETIME_SECONDS = 540;

    private const JWT_BACKDATE_SECONDS = 60;

    /** Installation tokens last an hour; refreshed ten minutes early. */
    private const TOKEN_CACHE_SECONDS = 3000;

    private const ETAG_CACHE_SECONDS = 86400;

    private const PER_PAGE = 100;

    private const MAX_PAGES = 20;

    private const TOKEN_CACHE_PREFIX = 'github:installation_token:';

    private const ETAG_CACHE_PREFIX = 'github:etag:';

    private const PERMISSIONS_CACHE_PREFIX = 'github:installation_permissions:';

    public const RATE_LIMITED_UNTIL_KEY = 'github:rate_limited_until';

    public const RATE_LIMIT_KEY = 'github:rate_limit';

    /**
     * Whether App ID, installation ID and private key are all saved.
     */
    public function isConfigured(): bool
    {
        return filled(app_config('github_app_id'))
            && filled(app_config('github_installation_id'))
            && ConfigService::githubPrivateKey() !== null;
    }

    /**
     * Whether syncing is switched on and the app is fully configured.
     */
    public function isEnabled(): bool
    {
        return is_feature_enabled('github_integration') && $this->isConfigured();
    }

    /**
     * GET one resource. With $useEtag, an unchanged resource returns GitHubResponse::unchanged().
     *
     * @param  array<string, string|int>  $query
     */
    public function get(string $path, array $query = [], bool $useEtag = true): GitHubResponse
    {
        return $this->send($path, $query, $useEtag);
    }

    /**
     * GET every page of a list. Only the first page carries an ETag: if it is
     * unchanged, the whole list is. $itemsKey names the array inside an object
     * response (e.g. "workflow_runs"); null means the response is the list.
     * Without $useEtag every page is read fresh, for data that must be recounted.
     *
     * @param  array<string, string|int>  $query
     */
    public function paginate(string $path, array $query = [], ?string $itemsKey = null, int $maxPages = self::MAX_PAGES, bool $useEtag = true): GitHubResponse
    {
        $items = [];
        $query['per_page'] = self::PER_PAGE;

        for ($page = 1; $page <= $maxPages; $page++) {
            $response = $this->send($path, [...$query, 'page' => $page], $useEtag && $page === 1);

            if (! $response->ok || $response->notModified) {
                return $response;
            }

            $pageItems = $itemsKey === null ? $response->body : ($response->body[$itemsKey] ?? []);
            $items = [...$items, ...(is_array($pageItems) ? $pageItems : [])];

            if (count($pageItems) < self::PER_PAGE) {
                break;
            }
        }

        return new GitHubResponse(true, 200, $items);
    }

    /**
     * The repositories the installation can see, and the remaining rate limit:
     * what Settings shows after "Test connection".
     */
    public function testConnection(): GitHubResponse
    {
        if (! $this->isConfigured()) {
            return GitHubResponse::failed('Enter the App ID, installation ID and private key first.');
        }

        return $this->send('/installation/repositories', ['per_page' => 1], false);
    }

    /**
     * The permissions the installation grants, e.g. ['actions' => 'read'], as
     * GitHub reported them with the current installation token.
     *
     * @return array<string, string>|GitHubResponse
     */
    public function permissions(): array|GitHubResponse
    {
        if (! $this->isConfigured()) {
            return GitHubResponse::failed('GitHub is not configured.');
        }

        $permissions = Cache::get($this->permissionsCacheKey());

        if (! is_array($permissions)) {
            Cache::forget($this->tokenCacheKey());
            $token = $this->installationToken();

            if ($token instanceof GitHubResponse) {
                return $token;
            }

            $permissions = Cache::get($this->permissionsCacheKey(), []);
        }

        return $permissions;
    }

    /**
     * The requests left this hour, as GitHub last reported them.
     *
     * @return array{remaining: int, limit: int, reset_at: string}|null
     */
    public function rateLimit(): ?array
    {
        return Cache::get(self::RATE_LIMIT_KEY);
    }

    public function rateLimitedUntil(): ?CarbonImmutable
    {
        $until = Cache::get(self::RATE_LIMITED_UNTIL_KEY);

        return $until !== null && CarbonImmutable::parse($until)->isFuture() ? CarbonImmutable::parse($until) : null;
    }

    /**
     * @param  array<string, string|int>  $query
     */
    private function send(string $path, array $query, bool $useEtag, bool $retryAuth = true): GitHubResponse
    {
        if (! $this->isConfigured()) {
            return GitHubResponse::failed('GitHub is not configured.');
        }

        if (($until = $this->rateLimitedUntil()) !== null) {
            return GitHubResponse::rateLimited($until);
        }

        $token = $this->installationToken();

        if ($token instanceof GitHubResponse) {
            return $token;
        }

        $etagKey = self::ETAG_CACHE_PREFIX.sha1($path.'?'.http_build_query($query));
        $request = $this->request()->withToken($token);

        if ($useEtag && ($etag = Cache::get($etagKey)) !== null) {
            $request = $request->withHeaders(['If-None-Match' => $etag]);
        }

        try {
            $response = $request->get(ltrim($path, '/'), $query);
        } catch (Throwable $e) {
            Log::error('GitHub request failed', ['path' => $path, 'error' => $e->getMessage()]);

            return GitHubResponse::failed('GitHub could not be reached.');
        }

        $this->rememberRateLimit($response);

        if ($response->status() === 304) {
            return GitHubResponse::unchanged();
        }

        // The cached token was revoked or the key replaced: fetch a new one once.
        if ($response->status() === 401 && $retryAuth) {
            Cache::forget($this->tokenCacheKey());

            return $this->send($path, $query, $useEtag, false);
        }

        if (($limited = $this->rateLimitFrom($response)) !== null) {
            return $limited;
        }

        if ($response->successful()) {
            if ($useEtag && filled($response->header('ETag'))) {
                Cache::put($etagKey, $response->header('ETag'), self::ETAG_CACHE_SECONDS);
            }

            $body = $response->json();

            return new GitHubResponse(true, $response->status(), is_array($body) ? $body : []);
        }

        return $this->refused($response, $path);
    }

    /**
     * A cached installation token, or a fresh one from GitHub. The token is
     * stored encrypted, so the cache store never holds it in the clear.
     */
    private function installationToken(): string|GitHubResponse
    {
        $cached = Cache::get($this->tokenCacheKey());

        if (is_string($cached)) {
            try {
                return Crypt::decryptString($cached);
            } catch (Throwable) {
                Cache::forget($this->tokenCacheKey());
            }
        }

        $jwt = $this->appJwt();

        if ($jwt === null) {
            return GitHubResponse::failed('The private key could not be read. Upload the .pem file GitHub gave you.');
        }

        $installationId = (int) app_config('github_installation_id');

        try {
            $response = $this->request()
                ->withToken($jwt)
                ->post("app/installations/{$installationId}/access_tokens");
        } catch (Throwable $e) {
            Log::error('GitHub installation token request failed', ['error' => $e->getMessage()]);

            return GitHubResponse::failed('GitHub could not be reached.');
        }

        $token = $response->json('token');

        if (! $response->successful() || ! is_string($token)) {
            return $this->refused($response, 'access_tokens', 'GitHub refused the app\'s credentials. Check the App ID, installation ID and private key.');
        }

        Cache::put($this->tokenCacheKey(), Crypt::encryptString($token), self::TOKEN_CACHE_SECONDS);

        // GitHub lists what the token may do; an owner can change it at any time,
        // so it is re-read with every new token.
        $permissions = $response->json('permissions');
        Cache::put($this->permissionsCacheKey(), is_array($permissions) ? $permissions : [], self::TOKEN_CACHE_SECONDS);

        return $token;
    }

    /**
     * The app's JWT (RS256), signed with its private key. Null when the key can't be read.
     */
    private function appJwt(): ?string
    {
        $key = openssl_pkey_get_private((string) ConfigService::githubPrivateKey());

        if ($key === false) {
            return null;
        }

        $now = time();
        $segments = [
            $this->base64Url((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT'])),
            $this->base64Url((string) json_encode([
                'iat' => $now - self::JWT_BACKDATE_SECONDS,
                'exp' => $now + self::JWT_LIFETIME_SECONDS,
                'iss' => (string) app_config('github_app_id'),
            ])),
        ];

        if (! openssl_sign(implode('.', $segments), $signature, $key, OPENSSL_ALGO_SHA256)) {
            return null;
        }

        $segments[] = $this->base64Url($signature);

        return implode('.', $segments);
    }

    private function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    /**
     * Changing the app or installation must never reuse the previous token.
     */
    private function tokenCacheKey(): string
    {
        return self::TOKEN_CACHE_PREFIX.app_config('github_app_id').':'.app_config('github_installation_id');
    }

    private function permissionsCacheKey(): string
    {
        return self::PERMISSIONS_CACHE_PREFIX.app_config('github_app_id').':'.app_config('github_installation_id');
    }

    private function request(): PendingRequest
    {
        return Http::baseUrl(self::BASE_URL.'/')
            ->withHeaders([
                'Accept' => 'application/vnd.github+json',
                'X-GitHub-Api-Version' => self::API_VERSION,
                'User-Agent' => self::USER_AGENT,
            ])
            ->connectTimeout(self::CONNECT_TIMEOUT_SECONDS)
            ->timeout(self::TIMEOUT_SECONDS)
            ->retry(self::RETRY_TIMES, self::RETRY_SLEEP_MS, fn (?Throwable $e) => $e instanceof ConnectionException, throw: false);
    }

    private function rememberRateLimit(Response $response): void
    {
        $remaining = $response->header('X-RateLimit-Remaining');
        $limit = $response->header('X-RateLimit-Limit');
        $reset = $response->header('X-RateLimit-Reset');

        if ($remaining === '' || $limit === '' || $reset === '') {
            return;
        }

        $resetAt = CarbonImmutable::createFromTimestamp((int) $reset);

        Cache::put(self::RATE_LIMIT_KEY, [
            'remaining' => (int) $remaining,
            'limit' => (int) $limit,
            'reset_at' => $resetAt->toIso8601String(),
        ], $resetAt);
    }

    /**
     * A primary limit (remaining 0) waits until GitHub's reset time; a secondary
     * limit (429, or 403 with Retry-After) waits as long as GitHub asks.
     */
    private function rateLimitFrom(Response $response): ?GitHubResponse
    {
        if (! in_array($response->status(), [403, 429], true)) {
            return null;
        }

        $until = null;

        if ($response->header('Retry-After') !== '') {
            $until = CarbonImmutable::now()->addSeconds((int) $response->header('Retry-After'));
        } elseif ($response->header('X-RateLimit-Remaining') === '0' && $response->header('X-RateLimit-Reset') !== '') {
            $until = CarbonImmutable::createFromTimestamp((int) $response->header('X-RateLimit-Reset'));
        } elseif ($response->status() === 429) {
            $until = CarbonImmutable::now()->addMinute();
        }

        if ($until === null) {
            return null;
        }

        Cache::put(self::RATE_LIMITED_UNTIL_KEY, $until->toIso8601String(), $until);
        Log::warning('GitHub rate limit reached', ['until' => $until->toIso8601String()]);

        return GitHubResponse::rateLimited($until);
    }

    private function refused(Response $response, string $path, ?string $error = null): GitHubResponse
    {
        $message = $response->json('message');
        $error ??= is_string($message) ? $message : 'GitHub answered '.$response->status().'.';

        Log::error('GitHub request was refused', ['path' => $path, 'status' => $response->status(), 'error' => $error]);

        return GitHubResponse::failed($error, $response->status());
    }
}
