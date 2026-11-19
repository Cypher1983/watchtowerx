<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Stores health_logs InnoDB-compressed. Lossless: compression is transparent to
 * every query. Measured on production data (after health-logs:slim) at about
 * 326 bytes/row, down from 2,940.
 *
 * Approved raw-SQL exception (see claudecode_rules.md): the schema builder has
 * no row-format option. ALGORITHM=INPLACE, LOCK=NONE rebuilds the table while
 * beacons keep writing. Needs innodb_file_per_table=ON; with innodb_strict_mode
 * ON (the default) MySQL refuses rather than silently ignoring the request.
 *
 * Best run after `php artisan health-logs:slim`, so the rebuild packs the
 * already slimmed rows.
 */
return new class extends Migration
{
    private const KEY_BLOCK_SIZE_KB = 4;

    public function up(): void
    {
        if (! $this->supportsInnoDbCompression()) {
            return;
        }

        DB::statement(sprintf(
            'ALTER TABLE health_logs ROW_FORMAT=COMPRESSED KEY_BLOCK_SIZE=%d, ALGORITHM=INPLACE, LOCK=NONE',
            self::KEY_BLOCK_SIZE_KB,
        ));
    }

    public function down(): void
    {
        if (! $this->supportsInnoDbCompression()) {
            return;
        }

        DB::statement('ALTER TABLE health_logs ROW_FORMAT=DYNAMIC KEY_BLOCK_SIZE=0, ALGORITHM=INPLACE, LOCK=NONE');
    }

    private function supportsInnoDbCompression(): bool
    {
        return in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true);
    }
};
