<?php

declare(strict_types=1);

namespace App\Services\Releases;

use App\Models\ProductRelease;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Refreshes the BeaconX release lines (one per major version) from the agent's
 * public GitHub tags. BeaconX publishes no support dates, so only the newest
 * version of each line is kept.
 */
class BeaconXReleaseSyncService
{
    private const TAGS_URL = 'https://api.github.com/repos/Cypher1983/beaconx/tags';

    /** GitHub's largest page; BeaconX has far fewer tags. */
    private const TAGS_PER_PAGE = 100;

    private const TIMEOUT_SECONDS = 15;

    /** Release tags only ("v9.1.0"); pre-releases and other tags are ignored. */
    private const RELEASE_TAG_PATTERN = '/^v?(\d+)\.(\d+)\.(\d+)$/';

    /**
     * @return int|null release lines stored, or null when the tags could not be fetched
     */
    public function sync(): ?int
    {
        $tags = $this->fetchTagNames();

        if ($tags === null) {
            return null;
        }

        $newestPerMajor = $this->newestPerMajor($tags);
        $fetchedAt = now();

        DB::transaction(function () use ($newestPerMajor, $fetchedAt) {
            foreach ($newestPerMajor as $major => $version) {
                ProductRelease::updateOrCreate(
                    ['product' => ProductRelease::PRODUCT_BEACONX, 'cycle' => (string) $major],
                    ['latest' => $version, 'fetched_at' => $fetchedAt],
                );
            }
        });

        return count($newestPerMajor);
    }

    /**
     * @return list<string>|null
     */
    private function fetchTagNames(): ?array
    {
        try {
            $response = Http::acceptJson()
                ->timeout(self::TIMEOUT_SECONDS)
                ->get(self::TAGS_URL, ['per_page' => self::TAGS_PER_PAGE]);
        } catch (ConnectionException $e) {
            Log::warning('Release sync: GitHub unreachable for BeaconX tags', ['error' => $e->getMessage()]);

            return null;
        }

        $tags = $response->successful() ? $response->json() : null;

        if (! is_array($tags) || ! array_is_list($tags)) {
            Log::warning('Release sync: unexpected BeaconX tags response', ['status' => $response->status()]);

            return null;
        }

        return array_values(array_filter(array_map(
            fn (mixed $tag) => is_array($tag) && is_string($tag['name'] ?? null) ? $tag['name'] : null,
            $tags,
        )));
    }

    /**
     * The newest release of each major version, without the "v" ("9" => "9.1.0").
     *
     * @param  list<string>  $tags
     * @return array<int, string>
     */
    private function newestPerMajor(array $tags): array
    {
        $newest = [];

        foreach ($tags as $tag) {
            if (preg_match(self::RELEASE_TAG_PATTERN, $tag, $parts) !== 1) {
                continue;
            }

            $version = "{$parts[1]}.{$parts[2]}.{$parts[3]}";
            $major = (int) $parts[1];

            if (! isset($newest[$major]) || version_compare($version, $newest[$major], '>')) {
                $newest[$major] = $version;
            }
        }

        return $newest;
    }
}
