<?php

declare(strict_types=1);

namespace App\Services\Releases;

use App\Models\ProductRelease;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Refreshes the PHP, Laravel, database, cache and OS release lines from the public endoflife.date
 * API. Requests carry only the product name. A product that cannot be fetched
 * keeps the rows it had.
 */
class EndOfLifeSyncService
{
    private const API_URL = 'https://endoflife.date/api/%s.json';

    private const TIMEOUT_SECONDS = 15;

    /** Products as endoflife.date names them, which are also their product_releases names. */
    public const PRODUCTS = [
        ProductRelease::PRODUCT_PHP => 'php',
        ProductRelease::PRODUCT_LARAVEL => 'laravel',
        // Database servers, as BeaconX reports database.server_version
        'mysql' => 'mysql',
        'mariadb' => 'mariadb',
        'postgresql' => 'postgresql',
        'mssqlserver' => 'mssqlserver',
        // Cache servers (cache.server_version)
        'redis' => 'redis',
        'valkey' => 'valkey',
        // Operating systems (runtime.os_name / os_version); CloudLinux is not listed there
        'ubuntu' => 'ubuntu',
        'debian' => 'debian',
        'almalinux' => 'almalinux',
        'rocky-linux' => 'rocky-linux',
        'centos' => 'centos',
        'centos-stream' => 'centos-stream',
        'rhel' => 'rhel',
        'alpine-linux' => 'alpine-linux',
        'amazon-linux' => 'amazon-linux',
    ];

    /** As the product_releases columns allow. */
    private const MAX_CYCLE_LENGTH = 30;

    private const MAX_VERSION_LENGTH = 50;

    /**
     * @return array<string, int|null> release lines stored per product, or null where the fetch failed
     */
    public function sync(): array
    {
        $result = [];

        foreach (self::PRODUCTS as $product => $slug) {
            $result[$product] = $this->syncProduct($product, $slug);
        }

        return $result;
    }

    private function syncProduct(string $product, string $slug): ?int
    {
        $cycles = $this->fetch($slug);

        if ($cycles === null) {
            return null;
        }

        $rows = array_values(array_filter(array_map(fn (mixed $cycle) => $this->row($cycle), $cycles)));
        $fetchedAt = now();

        DB::transaction(function () use ($product, $rows, $fetchedAt) {
            foreach ($rows as $row) {
                ProductRelease::updateOrCreate(
                    ['product' => $product, 'cycle' => $row['cycle']],
                    [...$row, 'fetched_at' => $fetchedAt],
                );
            }
        });

        return count($rows);
    }

    /**
     * @return list<mixed>|null
     */
    private function fetch(string $slug): ?array
    {
        try {
            $response = Http::acceptJson()->timeout(self::TIMEOUT_SECONDS)->get(sprintf(self::API_URL, $slug));
        } catch (ConnectionException $e) {
            Log::warning('Release sync: endoflife.date unreachable', ['product' => $slug, 'error' => $e->getMessage()]);

            return null;
        }

        $cycles = $response->successful() ? $response->json() : null;

        if (! is_array($cycles) || ! array_is_list($cycles)) {
            Log::warning('Release sync: unexpected endoflife.date response', ['product' => $slug, 'status' => $response->status()]);

            return null;
        }

        return $cycles;
    }

    /**
     * One endoflife.date cycle as a product_releases row, or null when it has no usable cycle.
     * "support" and "eol" are a date, or a boolean when there is none.
     *
     * @return array{cycle: string, latest: ?string, support_ends_on: ?string, eol_on: ?string, eol_reached: bool}|null
     */
    private function row(mixed $cycle): ?array
    {
        if (! is_array($cycle)) {
            return null;
        }

        $name = $this->text($cycle['cycle'] ?? null, self::MAX_CYCLE_LENGTH);

        if ($name === null) {
            return null;
        }

        return [
            'cycle' => $name,
            'latest' => $this->text($cycle['latest'] ?? null, self::MAX_VERSION_LENGTH),
            'support_ends_on' => $this->date($cycle['support'] ?? null),
            'eol_on' => $this->date($cycle['eol'] ?? null),
            'eol_reached' => ($cycle['eol'] ?? null) === true,
        ];
    }

    private function text(mixed $value, int $maxLength): ?string
    {
        if (! is_string($value) && ! is_int($value)) {
            return null;
        }

        $text = trim((string) $value);

        return $text !== '' && strlen($text) <= $maxLength ? $text : null;
    }

    private function date(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? $value : null;
    }
}
