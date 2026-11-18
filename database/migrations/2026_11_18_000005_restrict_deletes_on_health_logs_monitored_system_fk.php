<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Monitoring history must never be wiped as a side effect of deleting a system,
 * so the parent FK becomes an explicit RESTRICT (it was NO ACTION, which
 * made permanent deletes fail with an unhandled error).
 */
return new class extends Migration
{
    private const TABLE = 'health_logs';

    private const COLUMN = 'monitored_system_id';

    public function up(): void
    {
        $this->setOnDelete('restrict');
    }

    public function down(): void
    {
        $this->setOnDelete('no action');
    }

    private function setOnDelete(string $action): void
    {
        // The FK name differs between environments, so find it instead of assuming it.
        $existing = collect(Schema::getForeignKeys(self::TABLE))
            ->first(fn (array $fk) => $fk['columns'] === [self::COLUMN] && $fk['foreign_table'] === 'monitored_systems');

        // Existing rows already satisfy the constraint; skipping the re-check avoids a full table copy.
        Schema::withoutForeignKeyConstraints(function () use ($existing, $action) {
            Schema::table(self::TABLE, function (Blueprint $table) use ($existing, $action) {
                if ($existing !== null) {
                    $table->dropForeign($existing['name']);
                }

                $table->foreign(self::COLUMN)->references('id')->on('monitored_systems')->onDelete($action);
            });
        });
    }
};
