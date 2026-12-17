<?php

declare(strict_types=1);

namespace App\Services\MonitoredSystemServices;

/**
 * Splits a BeaconX health payload into the per-beacon metrics stored on the
 * health log and the slow-changing agent facts stored once per system, and
 * merges them back. Lossless up to normalize(): null-valued keys are dropped
 * (an absent key reads back as null) and key order is not significant.
 */
class HealthLogPayloadSplitter
{
    /**
     * Paths that are constant per agent across thousands of beacons
     * (measured on production data).
     */
    public const STATIC_PATHS = [
        ['runtime'],
        ['beaconx_version'],
        ['host'],
        ['os_updates'],
        ['security', 'file_permissions'],
        ['security', 'debug_mode'],
        // BeaconX 9.4+: settings, files and ports that change with a deploy or
        // a server change, not from one beacon to the next.
        ['security', 'php_config'],
        ['security', 'session_config'],
        ['security', 'exposed_files'],
        ['security', 'listening_ports'],
        ['security', 'ssh'],
        ['environment'],
        ['cache', 'driver'],
        ['database', 'driver'],
        ['database', 'connections_max'],
        ['database', 'server_version'],
        ['cache', 'server_version'],
    ];

    /**
     * @param  array<string, mixed>  $payload
     * @return array{0: array<string, mixed>, 1: array<string, mixed>} [metrics, facts]
     */
    public function split(array $payload): array
    {
        $metrics = $this->stripNulls($payload);
        $facts = [];

        foreach (self::STATIC_PATHS as $path) {
            if ($this->has($metrics, $path)) {
                $this->set($facts, $path, $this->get($metrics, $path));
                $this->forget($metrics, $path);
            }
        }

        return [$metrics, $facts];
    }

    /**
     * @param  array<string, mixed>  $metrics
     * @param  array<string, mixed>  $facts
     * @return array<string, mixed>
     */
    public function merge(array $metrics, array $facts): array
    {
        return array_replace_recursive($metrics, $facts);
    }

    /**
     * Canonical form for comparing payloads: no null-valued keys, sorted keys.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function normalize(array $payload): array
    {
        $payload = $this->stripNulls($payload);
        $this->sortKeys($payload);

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $facts
     */
    public function hash(array $facts): string
    {
        return hash('sha256', json_encode($this->normalize($facts), JSON_THROW_ON_ERROR));
    }

    /**
     * Drops null-valued keys from associative arrays; lists keep every element.
     */
    private function stripNulls(array $data): array
    {
        $isList = array_is_list($data);

        foreach ($data as $key => $value) {
            if ($value === null && ! $isList) {
                unset($data[$key]);
            } elseif (is_array($value)) {
                $data[$key] = $this->stripNulls($value);
            }
        }

        return $data;
    }

    private function sortKeys(array &$data): void
    {
        if (! array_is_list($data)) {
            ksort($data);
        }

        foreach ($data as &$value) {
            if (is_array($value)) {
                $this->sortKeys($value);
            }
        }
    }

    /**
     * @param  list<string>  $path
     */
    private function has(array $data, array $path): bool
    {
        foreach ($path as $segment) {
            if (! is_array($data) || ($data !== [] && array_is_list($data)) || ! array_key_exists($segment, $data)) {
                return false;
            }
            $data = $data[$segment];
        }

        return true;
    }

    /**
     * @param  list<string>  $path
     */
    private function get(array $data, array $path): mixed
    {
        foreach ($path as $segment) {
            $data = $data[$segment];
        }

        return $data;
    }

    /**
     * @param  list<string>  $path
     */
    private function set(array &$data, array $path, mixed $value): void
    {
        $ref = &$data;
        foreach ($path as $segment) {
            $ref[$segment] ??= [];
            $ref = &$ref[$segment];
        }
        $ref = $value;
    }

    /**
     * @param  list<string>  $path
     */
    private function forget(array &$data, array $path): void
    {
        $ref = &$data;
        foreach (array_slice($path, 0, -1) as $segment) {
            $ref = &$ref[$segment];
        }
        unset($ref[end($path)]);
    }
}
