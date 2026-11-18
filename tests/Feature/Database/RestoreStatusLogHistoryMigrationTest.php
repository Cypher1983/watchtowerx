<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemStatusLog;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// The test creates tables (DDL commits implicitly in MySQL), so a rollback cannot clean up.
uses(DatabaseTruncation::class);

function runRestoreStatusLogHistoryMigration(): void
{
    (require database_path('migrations/2026_11_18_000007_restore_status_log_history_from_backups.php'))->up();
}

afterEach(function () {
    Schema::dropIfExists('monitored_system_status_logs_backup_20260720');
    Schema::dropIfExists('monitored_system_status_logs_backup_20260722');
});

beforeEach(function () {
    $this->system = MonitoredSystem::factory()->create();

    // Mirror the deployed backups: the older one has no source column.
    DB::statement('CREATE TABLE monitored_system_status_logs_backup_20260720 AS SELECT id, monitored_system_id, status, checked_at, response_time, status_code, created_at, updated_at FROM monitored_system_status_logs WHERE 1 = 0');
    DB::statement('CREATE TABLE monitored_system_status_logs_backup_20260722 AS SELECT * FROM monitored_system_status_logs WHERE 1 = 0');

    $row = fn (int $id, string $status) => [
        'id' => $id, 'monitored_system_id' => $this->system->id, 'status' => $status,
        'checked_at' => now()->subDays(100), 'response_time' => 120, 'status_code' => '200',
        'created_at' => now()->subDays(100), 'updated_at' => now()->subDays(100),
    ];

    DB::table('monitored_system_status_logs_backup_20260720')->insert([$row(9001, 'Up'), $row(9002, 'Down')]);
    DB::table('monitored_system_status_logs_backup_20260722')->insert([$row(9003, 'Up') + ['source' => null]]);
});

it('restores every backed-up row with its original id', function () {
    runRestoreStatusLogHistoryMigration();

    expect(MonitoredSystemStatusLog::whereIn('id', [9001, 9002, 9003])->count())->toBe(3)
        ->and(MonitoredSystemStatusLog::find(9002)->status)->toBe('Down')
        ->and(MonitoredSystemStatusLog::find(9001)->source)->toBeNull();
});

it('is idempotent and leaves the backups untouched', function () {
    runRestoreStatusLogHistoryMigration();
    runRestoreStatusLogHistoryMigration();

    expect(MonitoredSystemStatusLog::count())->toBe(3)
        ->and(DB::table('monitored_system_status_logs_backup_20260720')->count())->toBe(2)
        ->and(DB::table('monitored_system_status_logs_backup_20260722')->count())->toBe(1);
});

it('does nothing when the backup tables do not exist', function () {
    Schema::drop('monitored_system_status_logs_backup_20260720');
    Schema::drop('monitored_system_status_logs_backup_20260722');

    runRestoreStatusLogHistoryMigration();

    expect(MonitoredSystemStatusLog::count())->toBe(0);
});
