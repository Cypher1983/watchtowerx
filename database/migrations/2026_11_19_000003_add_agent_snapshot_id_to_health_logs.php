<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Links a health log to the agent-facts snapshot that was moved out of its
 * meta_data, so the original payload is exactly reconstructable. NULL means the
 * row still holds its full original payload.
 *
 * Added as the last column with no index or FK so MySQL 8 applies it INSTANTly
 * (metadata only) on the large health_logs table; lookups go by the snapshot's
 * primary key, and snapshots are never deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('health_logs', function (Blueprint $table) {
            if (! Schema::hasColumn('health_logs', 'agent_snapshot_id')) {
                $table->unsignedBigInteger('agent_snapshot_id')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('health_logs', function (Blueprint $table) {
            $table->dropColumn('agent_snapshot_id');
        });
    }
};
