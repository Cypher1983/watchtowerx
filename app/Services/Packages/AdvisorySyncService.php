<?php

declare(strict_types=1);

namespace App\Services\Packages;

use App\Models\MonitoredSystemPackage;
use App\Models\PackageAdvisory;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Refreshes the security advisories of the packages sites have installed from
 * Packagist's public advisories API. Requests carry only package names. A
 * batch that cannot be fetched keeps the advisories it had.
 */
class AdvisorySyncService
{
    private const API_URL = 'https://packagist.org/api/security-advisories/';

    private const TIMEOUT_SECONDS = 30;

    /** Package names per request; Packagist takes them as a POST form. */
    private const BATCH_SIZE = 100;

    /** As the package_advisories columns allow. */
    private const MAX_ADVISORY_ID_LENGTH = 50;

    private const MAX_TITLE_LENGTH = 500;

    private const MAX_LINK_LENGTH = 500;

    private const MAX_CVE_LENGTH = 50;

    private const MAX_AFFECTED_VERSIONS_LENGTH = 65535;

    /**
     * @return array{packages: int, advisories: int, failed_batches: int}
     */
    public function sync(): array
    {
        $names = MonitoredSystemPackage::installed()->distinct()->orderBy('name')->pluck('name');
        $result = ['packages' => $names->count(), 'advisories' => 0, 'failed_batches' => 0];

        foreach ($names->chunk(self::BATCH_SIZE) as $batch) {
            $requested = $batch->values()->all();
            $advisories = $this->fetch($requested);

            if ($advisories === null) {
                $result['failed_batches']++;

                continue;
            }

            $result['advisories'] += $this->store($advisories, $requested);
        }

        return $result;
    }

    /**
     * @param  list<string>  $names
     * @return array<mixed>|null advisories by package name
     */
    private function fetch(array $names): ?array
    {
        try {
            $response = Http::acceptJson()->asForm()->timeout(self::TIMEOUT_SECONDS)
                ->post(self::API_URL, ['packages' => $names]);
        } catch (ConnectionException $e) {
            Log::warning('Advisory sync: Packagist unreachable', ['error' => $e->getMessage()]);

            return null;
        }

        $advisories = $response->successful() ? $response->json('advisories') : null;

        // No advisories at all comes back as an empty JSON list, some as an object.
        if (! is_array($advisories)) {
            Log::warning('Advisory sync: unexpected Packagist response', ['status' => $response->status()]);

            return null;
        }

        return $advisories;
    }

    /**
     * @param  array<mixed>  $advisories
     * @param  list<string>  $requested
     */
    private function store(array $advisories, array $requested): int
    {
        $fetchedAt = now();
        $rows = [];

        foreach ($advisories as $packageName => $entries) {
            // Only the packages asked for are stored, whatever else the response holds.
            if (! in_array($packageName, $requested, true) || ! is_array($entries)) {
                continue;
            }

            foreach ($entries as $entry) {
                $row = $this->row($entry, $packageName);

                if ($row !== null) {
                    $rows[] = $row;
                }
            }
        }

        DB::transaction(function () use ($rows, $fetchedAt) {
            foreach ($rows as $row) {
                PackageAdvisory::updateOrCreate(
                    ['advisory_id' => $row['advisory_id']],
                    [...$row, 'fetched_at' => $fetchedAt],
                );
            }
        });

        return count($rows);
    }

    /**
     * One Packagist advisory as a package_advisories row, or null when it lacks
     * an id, a title or the versions it affects.
     *
     * @return array<string, mixed>|null
     */
    private function row(mixed $entry, string $packageName): ?array
    {
        if (! is_array($entry)) {
            return null;
        }

        $advisoryId = $this->text($entry['advisoryId'] ?? null, self::MAX_ADVISORY_ID_LENGTH);
        $title = $this->text($entry['title'] ?? null, self::MAX_TITLE_LENGTH, truncate: true);
        $affected = $this->text($entry['affectedVersions'] ?? null, self::MAX_AFFECTED_VERSIONS_LENGTH);

        if ($advisoryId === null || $title === null || $affected === null) {
            return null;
        }

        $severity = $entry['severity'] ?? null;

        return [
            'advisory_id' => $advisoryId,
            'package_name' => $packageName,
            'title' => $title,
            'link' => $this->link($entry['link'] ?? null),
            'cve' => $this->text($entry['cve'] ?? null, self::MAX_CVE_LENGTH),
            'affected_versions' => $affected,
            'severity' => in_array($severity, PackageAdvisory::SEVERITIES, true) ? $severity : null,
            'reported_at' => $this->time($entry['reportedAt'] ?? null),
        ];
    }

    private function text(mixed $value, int $maxLength, bool $truncate = false): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        $text = trim($value);

        if (mb_strlen($text) > $maxLength) {
            return $truncate ? mb_substr($text, 0, $maxLength) : null;
        }

        return $text;
    }

    /** Shown as a link, so only an https URL is kept. */
    private function link(mixed $value): ?string
    {
        $link = $this->text($value, self::MAX_LINK_LENGTH);

        return $link !== null && filter_var($link, FILTER_VALIDATE_URL) !== false && str_starts_with($link, 'https://') ? $link : null;
    }

    /** Packagist gives UTC ("2026-12-07 03:07:02"); stored in the app timezone. */
    private function time(mixed $value): ?Carbon
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return Carbon::parse($value, 'UTC')->setTimezone(config('app.timezone'));
        } catch (Throwable) {
            return null;
        }
    }
}
