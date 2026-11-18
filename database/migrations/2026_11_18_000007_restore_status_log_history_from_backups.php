<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * storage/app/documentation/cleanup_sites_19_33_34.sql hard-deleted the status
 * history of systems 19, 33 and 34 after copying it into two backup tables.
 * Those backups are the only remaining copy, so copy the rows back (original
 * ids, which are unused). Idempotent: rows already present are skipped. The
 * backup tables are left untouched.
 */
return new class extends Migration
{
    private const TARGET = 'monitored_system_status_logs';

    private const COLUMNS = ['id', 'monitored_system_id', 'status', 'checked_at', 'response_time', 'status_code', 'created_at', 'updated_at'];

    private const BACKUPS = [
        'monitored_system_status_logs_backup_20260720',
        'monitored_system_status_logs_backup_20260722',
    ];

    public function up(): void
    {
        foreach (self::BACKUPS as $backup) {
            if (! Schema::hasTable($backup)) {
                continue;
            }

            // The 20260720 backup predates the source column; restored rows keep source NULL (unknown).
            DB::table(self::TARGET)->insertUsing(
                self::COLUMNS,
                DB::table("{$backup} as b")
                    ->select(array_map(fn (string $column) => "b.{$column}", self::COLUMNS))
                    ->whereExists(fn (Builder $query) => $query->select('monitored_systems.id')
                        ->from('monitored_systems')
                        ->whereColumn('monitored_systems.id', 'b.monitored_system_id'))
                    ->whereNotExists(fn (Builder $query) => $query->select('t.id')
                        ->from(self::TARGET.' as t')
                        ->whereColumn('t.id', 'b.id'))
            );
        }
    }

    public function down(): void
    {
        // Intentionally irreversible: removing restored history would recreate the data loss.
    }
};
