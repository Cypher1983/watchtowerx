<?php

declare(strict_types=1);

/**
 * Anonymised BeaconX payloads in the shapes production agents send.
 *
 * @return array<string, array<string, mixed>>
 */
return [
    'mssql agent' => [
        'failed_jobs' => 0,
        'pending_jobs' => 0,
        'processed_jobs_today' => 0,
        'uptime' => 25107461,
        'network' => ['rx' => 0, 'tx' => 0],
        'disk_io' => ['reads' => 1.55, 'writes' => 0.46],
        'logs' => ['laravel.log' => 208674423, 'laravel-worker.log' => 0],
        'sessions' => 0,
        'database' => [
            'status' => 'healthy',
            'driver' => 'sqlsrv',
            'latency_ms' => 0.76,
            'locks' => null,
            'connections_active' => 1,
            'connections_max' => null,
            'connections_used_pct' => null,
            'long_running_queries' => 0,
            'deadlocks' => null,
            'buffer_pool_hit_ratio' => null,
            'mssql_tempdb_used_mb' => null,
            'mssql_fragmented_indexes' => [
                ['table' => 'orders_tags', 'index' => null, 'fragmentation_pct' => 99.1],
                ['table' => 'orders', 'index' => 'PK__orders', 'fragmentation_pct' => 95.6],
            ],
            'size_mb' => 229704,
            'largest_tables' => [
                ['table' => 'orders', 'size_mb' => 19355.22],
                ['table' => 'order_lines', 'size_mb' => 12562.81],
            ],
        ],
        'cache' => ['driver' => 'array', 'size' => 0, 'hits' => 0, 'misses' => 0],
        'avg_response_time' => 0,
        'security' => [
            'ssl_expiry' => 20835943,
            'file_permissions' => [
                '.env' => ['exists' => true, 'writable' => true, 'readable' => true],
                'storage' => ['exists' => true, 'writable' => true, 'readable' => true],
            ],
        ],
        'runtime' => ['php' => '8.2.28', 'laravel' => '11.55.1'],
        'timestamp' => '2026-08-26T07:42:25.839707Z',
    ],

    'mysql agent' => [
        'system' => ['cpu' => 12.5, 'ram' => 61.2, 'disk' => 40.0],
        'workload' => ['failed' => 2, 'pending' => 0],
        'database' => [
            'status' => 'healthy',
            'driver' => 'mysql',
            'latency_ms' => 1.2,
            'connections_active' => 7,
            'connections_max' => 151,
            'connections_used_pct' => 4.6,
            'slow_queries' => 3,
            'replication_lag_seconds' => null,
        ],
        'cache' => ['driver' => 'redis', 'hits' => 1200, 'misses' => 31],
        'security' => [
            'ssl_expiry' => null,
            'file_permissions' => ['.env' => ['exists' => true, 'writable' => false, 'readable' => true]],
        ],
        'runtime' => ['php' => '8.4.1', 'laravel' => '12.62.0'],
        'logs' => [],
        'performance' => ['avg_ms' => 210, 'samples' => [180, null, 240]],
        'timestamp' => '2026-11-18T09:00:00.000000Z',
    ],

    'minimal agent' => [
        'system' => ['cpu' => 3.0, 'ram' => 20.0, 'disk' => 10.0],
    ],
];
