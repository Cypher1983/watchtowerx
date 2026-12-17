<?php

declare(strict_types=1);

namespace App\Services\Packages;

use App\Models\MonitoredSystemNpmPackage;
use App\Models\NpmAdvisory;
use App\Models\NpmAdvisoryMatch;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Asks OSV.dev which advisories affect the npm package versions sites have
 * installed. OSV matches the exact versions itself, so each answer is stored
 * as it is: one npm_advisory_matches row per advisory, name and version, with
 * the advisory's details fetched once (again when OSV says it changed).
 * Requests carry only package names and versions. A batch that cannot be
 * fetched keeps the matches it had.
 */
class NpmAdvisorySyncService
{
    private const BATCH_URL = 'https://api.osv.dev/v1/querybatch';

    private const VULN_URL = 'https://api.osv.dev/v1/vulns/';

    /** Where an advisory without an https reference of its own is shown. */
    private const OSV_PAGE_URL = 'https://osv.dev/vulnerability/';

    private const ECOSYSTEM = 'npm';

    private const TIMEOUT_SECONDS = 30;

    /** Queries per request; OSV takes up to 1000. */
    private const BATCH_SIZE = 500;

    /** OSV ids: GHSA-xxxx-xxxx-xxxx, MAL-2024-1, CVE-…; also used in a URL. */
    private const ID_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9._:-]{0,49}$/';

    /** GitHub's severity, as OSV passes it on in database_specific. */
    private const SEVERITY_MAP = [
        'CRITICAL' => 'critical',
        'HIGH' => 'high',
        'MODERATE' => 'medium',
        'MEDIUM' => 'medium',
        'LOW' => 'low',
    ];

    /** As the npm_advisories columns allow. */
    private const MAX_TITLE_LENGTH = 500;

    private const MAX_LINK_LENGTH = 500;

    private const MAX_CVE_LENGTH = 50;

    /**
     * @return array{packages: int, advisories: int, failed_batches: int}
     */
    public function sync(): array
    {
        $installed = MonitoredSystemNpmPackage::installed()
            ->select(['name', 'version'])->distinct()->orderBy('name')->orderBy('version')
            ->get()->map(fn (MonitoredSystemNpmPackage $package) => ['name' => $package->name, 'version' => $package->version]);
        $result = ['packages' => $installed->count(), 'advisories' => 0, 'failed_batches' => 0];

        foreach ($installed->chunk(self::BATCH_SIZE) as $batch) {
            $queried = $batch->values()->all();
            $answers = $this->query($queried);

            if ($answers === null) {
                $result['failed_batches']++;

                continue;
            }

            $result['advisories'] += $this->store($queried, $answers);
        }

        return $result;
    }

    /**
     * OSV's answer per query, in the order asked: the advisory ids with when
     * each last changed, and whether the list is complete.
     *
     * @param  list<array{name: string, version: string}>  $queried
     * @return list<array{ids: array<string, string|null>, complete: bool}>|null
     */
    private function query(array $queried): ?array
    {
        $queries = array_map(fn (array $package) => [
            'package' => ['name' => $package['name'], 'ecosystem' => self::ECOSYSTEM],
            'version' => $package['version'],
        ], $queried);

        try {
            $response = Http::acceptJson()->timeout(self::TIMEOUT_SECONDS)->post(self::BATCH_URL, ['queries' => $queries]);
        } catch (ConnectionException $e) {
            Log::warning('npm advisory sync: OSV unreachable', ['error' => $e->getMessage()]);

            return null;
        }

        $results = $response->successful() ? $response->json('results') : null;

        if (! is_array($results) || ! array_is_list($results) || count($results) !== count($queried)) {
            Log::warning('npm advisory sync: unexpected OSV response', ['status' => $response->status()]);

            return null;
        }

        return array_map(fn (mixed $result) => $this->answer($result), $results);
    }

    /**
     * @return array{ids: array<string, string|null>, complete: bool}
     */
    private function answer(mixed $result): array
    {
        $ids = [];

        foreach ((is_array($result) && is_array($result['vulns'] ?? null)) ? $result['vulns'] : [] as $vuln) {
            $id = is_array($vuln) ? ($vuln['id'] ?? null) : null;

            if (is_string($id) && preg_match(self::ID_PATTERN, $id) === 1) {
                $ids[$id] = is_string($vuln['modified'] ?? null) ? $vuln['modified'] : null;
            }
        }

        // OSV pages a long answer; the rest of it is not asked for, so what is
        // stored for that version is only added to, never unmatched.
        return ['ids' => $ids, 'complete' => ! (is_array($result) && ! empty($result['next_page_token']))];
    }

    /**
     * @param  list<array{name: string, version: string}>  $queried
     * @param  list<array{ids: array<string, string|null>, complete: bool}>  $answers
     */
    private function store(array $queried, array $answers): int
    {
        $advisories = $this->advisories($answers);
        $now = now();

        DB::transaction(function () use ($queried, $answers, $advisories, $now) {
            foreach ($queried as $index => $package) {
                $this->storeMatches($package, $answers[$index], $advisories, $now);
            }
        });

        return count($advisories);
    }

    /**
     * The stored advisory of every id answered, fetching the details of those
     * new or changed since they were fetched. An id whose details cannot be
     * fetched and that was never stored is left out.
     *
     * @param  list<array{ids: array<string, string|null>, complete: bool}>  $answers
     * @return array<string, int> advisory row ids by OSV id
     */
    private function advisories(array $answers): array
    {
        $modified = [];

        foreach ($answers as $answer) {
            $modified = array_merge($modified, $answer['ids']);
        }

        $stored = NpmAdvisory::whereIn('advisory_id', array_keys($modified))->get()->keyBy('advisory_id');
        $rows = [];

        foreach ($modified as $id => $changedAt) {
            $advisory = $stored->get($id);

            if ($advisory === null || $this->changedSince($changedAt, $advisory->fetched_at)) {
                $advisory = $this->fetchAdvisory((string) $id) ?? $advisory;
            }

            if ($advisory !== null) {
                $rows[(string) $id] = $advisory->id;
            }
        }

        return $rows;
    }

    private function changedSince(?string $changedAt, Carbon $fetchedAt): bool
    {
        $changed = $this->time($changedAt);

        return $changed === null || $changed->greaterThan($fetchedAt);
    }

    private function fetchAdvisory(string $id): ?NpmAdvisory
    {
        try {
            $response = Http::acceptJson()->timeout(self::TIMEOUT_SECONDS)->get(self::VULN_URL.$id);
        } catch (ConnectionException $e) {
            Log::warning('npm advisory sync: OSV unreachable', ['id' => $id, 'error' => $e->getMessage()]);

            return null;
        }

        $vuln = $response->successful() ? $response->json() : null;

        if (! is_array($vuln) || ($vuln['id'] ?? null) !== $id) {
            Log::warning('npm advisory sync: unexpected OSV advisory', ['id' => $id, 'status' => $response->status()]);

            return null;
        }

        return NpmAdvisory::updateOrCreate(['advisory_id' => $id], [
            'title' => $this->text($vuln['summary'] ?? null, self::MAX_TITLE_LENGTH) ?? $id,
            'link' => $this->link($vuln['references'] ?? null) ?? self::OSV_PAGE_URL.$id,
            'cve' => $this->cve($vuln['aliases'] ?? null),
            'severity' => $this->severity($vuln['database_specific'] ?? null),
            'published_at' => $this->time($vuln['published'] ?? null),
            'withdrawn_at' => $this->time($vuln['withdrawn'] ?? null),
            'fetched_at' => now(),
        ]);
    }

    /**
     * @param  array{name: string, version: string}  $package
     * @param  array{ids: array<string, string|null>, complete: bool}  $answer
     * @param  array<string, int>  $advisories
     */
    private function storeMatches(array $package, array $answer, array $advisories, Carbon $now): void
    {
        $matchedIds = [];

        foreach (array_keys($answer['ids']) as $id) {
            $advisoryId = $advisories[(string) $id] ?? null;

            if ($advisoryId === null) {
                continue;
            }

            $matchedIds[] = $advisoryId;
            $match = NpmAdvisoryMatch::firstOrNew([
                'npm_advisory_id' => $advisoryId,
                'package_name' => $package['name'],
                'version' => $package['version'],
            ], ['first_matched_at' => $now]);
            $match->fill(['last_matched_at' => $now, 'unmatched_at' => null])->save();
        }

        if (! $answer['complete']) {
            return;
        }

        NpmAdvisoryMatch::where('package_name', $package['name'])
            ->where('version', $package['version'])
            ->whereNull('unmatched_at')
            ->whereNotIn('npm_advisory_id', $matchedIds)
            ->update(['unmatched_at' => $now]);
    }

    private function text(mixed $value, int $maxLength): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        return mb_substr(trim($value), 0, $maxLength);
    }

    /** The advisory's own page among its references, https only. */
    private function link(mixed $references): ?string
    {
        foreach (is_array($references) ? $references : [] as $reference) {
            $url = is_array($reference) ? ($reference['url'] ?? null) : null;

            if (($reference['type'] ?? null) === 'ADVISORY' && is_string($url) && mb_strlen($url) <= self::MAX_LINK_LENGTH
                && str_starts_with($url, 'https://') && filter_var($url, FILTER_VALIDATE_URL) !== false) {
                return $url;
            }
        }

        return null;
    }

    private function cve(mixed $aliases): ?string
    {
        foreach (is_array($aliases) ? $aliases : [] as $alias) {
            if (is_string($alias) && str_starts_with($alias, 'CVE-') && mb_strlen($alias) <= self::MAX_CVE_LENGTH) {
                return $alias;
            }
        }

        return null;
    }

    private function severity(mixed $databaseSpecific): ?string
    {
        $severity = is_array($databaseSpecific) ? ($databaseSpecific['severity'] ?? null) : null;

        return is_string($severity) ? (self::SEVERITY_MAP[strtoupper($severity)] ?? null) : null;
    }

    /** OSV gives RFC 3339 times in UTC; stored in the app timezone. */
    private function time(mixed $value): ?Carbon
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return Carbon::parse($value)->setTimezone(config('app.timezone'));
        } catch (Throwable) {
            return null;
        }
    }
}
