<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use App\Models\NpmAdvisory;
use App\Models\NpmAdvisoryMatch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

function installNpm(MonitoredSystem $system, string $name, string $version, bool $removed = false): void
{
    $system->npmPackages()->create([
        'name' => $name,
        'version' => $version,
        'first_seen_at' => now(),
        'last_seen_at' => now(),
        'removed_at' => $removed ? now() : null,
    ]);
}

function osvVuln(array $overrides = []): array
{
    return array_merge([
        'id' => 'GHSA-jr5f-v2jv-69x6',
        'summary' => 'axios Requests Vulnerable To Possible SSRF and Credential Leakage via Absolute URL',
        'aliases' => ['CVE-2025-27152'],
        'modified' => '2026-12-01T10:00:00Z',
        'published' => '2025-03-07T15:16:00Z',
        'database_specific' => ['severity' => 'HIGH'],
        'references' => [
            ['type' => 'WEB', 'url' => 'https://github.com/axios/axios/issues/6463'],
            ['type' => 'ADVISORY', 'url' => 'https://nvd.nist.gov/vuln/detail/CVE-2025-27152'],
        ],
    ], $overrides);
}

/** @param  list<list<string>>  $idsPerQuery */
function osvBatch(array $idsPerQuery): array
{
    return ['results' => array_map(
        fn (array $ids) => $ids === [] ? new stdClass : ['vulns' => array_map(fn (string $id) => ['id' => $id, 'modified' => '2026-12-01T10:00:00Z'], $ids)],
        $idsPerQuery,
    )];
}

beforeEach(function () {
    $this->system = MonitoredSystem::factory()->create();
    Http::preventStrayRequests();
});

it('stores the advisories OSV gives for each installed npm version', function () {
    installNpm($this->system, 'axios', '1.7.9');
    Http::fake([
        'api.osv.dev/v1/querybatch' => Http::response(osvBatch([['GHSA-jr5f-v2jv-69x6']])),
        'api.osv.dev/v1/vulns/GHSA-jr5f-v2jv-69x6' => Http::response(osvVuln()),
    ]);

    $this->artisan('advisories:sync')->assertSuccessful();

    $advisory = NpmAdvisory::sole();
    $match = NpmAdvisoryMatch::sole();

    expect($advisory->only(['advisory_id', 'cve', 'severity', 'link']))->toBe([
        'advisory_id' => 'GHSA-jr5f-v2jv-69x6',
        'cve' => 'CVE-2025-27152',
        'severity' => 'high',
        'link' => 'https://nvd.nist.gov/vuln/detail/CVE-2025-27152',
    ])->and($advisory->title)->toStartWith('axios Requests')
        ->and($match->only(['npm_advisory_id', 'package_name', 'version', 'unmatched_at']))->toBe([
            'npm_advisory_id' => $advisory->id,
            'package_name' => 'axios',
            'version' => '1.7.9',
            'unmatched_at' => null,
        ]);
});

it('asks once for each installed name and version, never for removed ones', function () {
    installNpm($this->system, 'axios', '1.7.9');
    installNpm(MonitoredSystem::factory()->create(), 'axios', '1.7.9');
    installNpm($this->system, 'semver', '5.7.1', removed: true);
    Http::fake(['api.osv.dev/v1/querybatch' => Http::response(osvBatch([[]]))]);

    $this->artisan('advisories:sync')->assertSuccessful();

    Http::assertSent(fn (Request $request) => $request->url() === 'https://api.osv.dev/v1/querybatch'
        && $request->data() === ['queries' => [['package' => ['name' => 'axios', 'ecosystem' => 'npm'], 'version' => '1.7.9']]]);
    expect(NpmAdvisory::count())->toBe(0);
});

it('maps severities, and falls back to the OSV page and the id', function () {
    installNpm($this->system, 'lodash', '4.17.20');
    Http::fake([
        'api.osv.dev/v1/querybatch' => Http::response(osvBatch([['GHSA-aaaa-bbbb-cccc']])),
        'api.osv.dev/v1/vulns/*' => Http::response(osvVuln([
            'id' => 'GHSA-aaaa-bbbb-cccc',
            'summary' => '',
            'aliases' => [],
            'database_specific' => ['severity' => 'MODERATE'],
            'references' => [['type' => 'ADVISORY', 'url' => 'http://example.com/plain']],
        ])),
    ]);

    $this->artisan('advisories:sync')->assertSuccessful();

    expect(NpmAdvisory::sole()->only(['title', 'link', 'cve', 'severity']))->toBe([
        'title' => 'GHSA-aaaa-bbbb-cccc',
        'link' => 'https://osv.dev/vulnerability/GHSA-aaaa-bbbb-cccc',
        'cve' => null,
        'severity' => 'medium',
    ]);
});

it('fetches an advisory again only when OSV says it changed', function () {
    installNpm($this->system, 'axios', '1.7.9');
    NpmAdvisory::create(['advisory_id' => 'GHSA-jr5f-v2jv-69x6', 'title' => 'Stored', 'fetched_at' => now()]);
    Http::fake(['api.osv.dev/v1/querybatch' => Http::response(osvBatch([['GHSA-jr5f-v2jv-69x6']]))]);

    $this->artisan('advisories:sync')->assertSuccessful();

    Http::assertSentCount(1);
    expect(NpmAdvisory::sole()->title)->toBe('Stored')
        ->and(NpmAdvisoryMatch::count())->toBe(1);
});

it('unmatches an advisory OSV no longer gives, and matches it again when it does', function () {
    installNpm($this->system, 'axios', '1.7.9');
    Http::fake([
        'api.osv.dev/v1/querybatch' => Http::sequence()
            ->push(osvBatch([['GHSA-jr5f-v2jv-69x6']]))
            ->push(osvBatch([[]]))
            ->push(osvBatch([['GHSA-jr5f-v2jv-69x6']])),
        'api.osv.dev/v1/vulns/*' => Http::response(osvVuln()),
    ]);

    $this->artisan('advisories:sync')->assertSuccessful();
    $this->artisan('advisories:sync')->assertSuccessful();
    expect(NpmAdvisoryMatch::sole()->unmatched_at)->not->toBeNull()
        ->and(NpmAdvisoryMatch::current()->count())->toBe(0);

    $this->artisan('advisories:sync')->assertSuccessful();
    expect(NpmAdvisoryMatch::sole()->unmatched_at)->toBeNull()
        ->and(NpmAdvisoryMatch::current()->count())->toBe(1);
});

it('keeps what it has when OSV pages an answer', function () {
    installNpm($this->system, 'axios', '1.7.9');
    $advisory = NpmAdvisory::create(['advisory_id' => 'GHSA-old0-0000-0000', 'title' => 'Old', 'fetched_at' => now()]);
    NpmAdvisoryMatch::create(['npm_advisory_id' => $advisory->id, 'package_name' => 'axios', 'version' => '1.7.9', 'first_matched_at' => now(), 'last_matched_at' => now()]);
    Http::fake(['api.osv.dev/v1/querybatch' => Http::response(['results' => [['vulns' => [], 'next_page_token' => 'abc']]])]);

    $this->artisan('advisories:sync')->assertSuccessful();

    expect(NpmAdvisoryMatch::sole()->unmatched_at)->toBeNull();
});

it('leaves out withdrawn advisories as current matches', function () {
    installNpm($this->system, 'axios', '1.7.9');
    Http::fake([
        'api.osv.dev/v1/querybatch' => Http::response(osvBatch([['GHSA-jr5f-v2jv-69x6']])),
        'api.osv.dev/v1/vulns/*' => Http::response(osvVuln(['withdrawn' => '2026-12-10T00:00:00Z'])),
    ]);

    $this->artisan('advisories:sync')->assertSuccessful();

    expect(NpmAdvisory::sole()->withdrawn_at)->not->toBeNull()
        ->and(NpmAdvisoryMatch::current()->count())->toBe(0);
});

it('fails and keeps stored matches when OSV is unreachable or answers oddly', function (mixed $response) {
    installNpm($this->system, 'axios', '1.7.9');
    $advisory = NpmAdvisory::create(['advisory_id' => 'GHSA-old0-0000-0000', 'title' => 'Old', 'fetched_at' => now()]);
    NpmAdvisoryMatch::create(['npm_advisory_id' => $advisory->id, 'package_name' => 'axios', 'version' => '1.7.9', 'first_matched_at' => now(), 'last_matched_at' => now()]);
    Http::fake(['api.osv.dev/v1/querybatch' => $response]);

    $this->artisan('advisories:sync')->assertFailed();

    expect(NpmAdvisoryMatch::sole()->unmatched_at)->toBeNull();
})->with([
    'server error' => fn () => Http::response('', 500),
    'wrong count' => fn () => Http::response(['results' => []]),
    'not json' => fn () => Http::response('oops'),
]);

it('skips ids that are not safe to put in a URL, and advisories it cannot fetch', function () {
    installNpm($this->system, 'axios', '1.7.9');
    Http::fake([
        'api.osv.dev/v1/querybatch' => Http::response(osvBatch([['../../etc', 'GHSA-gone-0000-0000']])),
        'api.osv.dev/v1/vulns/*' => Http::response('', 404),
    ]);

    $this->artisan('advisories:sync')->assertSuccessful();

    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '..'));
    expect(NpmAdvisory::count())->toBe(0)->and(NpmAdvisoryMatch::count())->toBe(0);
});
