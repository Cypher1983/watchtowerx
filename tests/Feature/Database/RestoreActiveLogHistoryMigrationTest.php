<?php

declare(strict_types=1);

use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemActiveLog;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// The test creates tables (DDL commits implicitly in MySQL), so a rollback cannot clean up.
uses(DatabaseTruncation::class);

function runRestoreActiveLogHistoryMigration(): void
{
    (require database_path('migrations/2026_11_18_000008_restore_active_log_history_from_backups.php'))->up();
}

afterEach(function () {
    Schema::dropIfExists('monitored_system_active_logs_backup_20260720');
});

it('restores backed-up activation history once, keeping timestamps and ids', function () {
    $system = MonitoredSystem::factory()->create();

    DB::statement('CREATE TABLE monitored_system_active_logs_backup_20260720 AS SELECT * FROM monitored_system_active_logs WHERE 1 = 0');
    DB::table('monitored_system_active_logs_backup_20260720')->insert([
        'id' => 12, 'system_id' => $system->id, 'changed_at' => '2026-06-19 12:57:47',
        'is_active' => 1, 'created_at' => '2026-06-19 12:57:47', 'updated_at' => '2026-06-19 12:57:47',
    ]);

    runRestoreActiveLogHistoryMigration();
    runRestoreActiveLogHistoryMigration();

    expect(MonitoredSystemActiveLog::count())->toBe(1)
        ->and(MonitoredSystemActiveLog::find(12)->changed_at->toDateTimeString())->toBe('2026-06-19 12:57:47')
        ->and($system->activeLogs()->count())->toBe(1);
});
