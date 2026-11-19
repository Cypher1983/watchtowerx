<?php

declare(strict_types=1);

use App\Models\HealthLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

function healthLogsRowFormat(): array
{
    $table = DB::table('information_schema.TABLES')
        ->where('TABLE_SCHEMA', DB::connection()->getDatabaseName())
        ->where('TABLE_NAME', 'health_logs')
        ->first(['ROW_FORMAT as row_format', 'CREATE_OPTIONS as options']);

    return [$table->row_format, $table->options];
}

it('stores health_logs compressed with 4 KB pages', function () {
    [$format, $options] = healthLogsRowFormat();

    expect($format)->toBe('Compressed')
        ->and($options)->toContain('KEY_BLOCK_SIZE=4');
});

it('reads and writes health logs normally on the compressed table', function () {
    $log = HealthLog::factory()->create(['meta_data' => ['database' => ['latency_ms' => 1.5]]]);

    expect($log->fresh()->meta_data)->toBe(['database' => ['latency_ms' => 1.5]]);
});

it('restores the dynamic row format on rollback', function () {
    $migration = require database_path('migrations/2026_11_19_000004_compress_health_logs.php');

    $migration->down();
    expect(healthLogsRowFormat()[0])->toBe('Dynamic');

    $migration->up();
    expect(healthLogsRowFormat()[0])->toBe('Compressed');
});
