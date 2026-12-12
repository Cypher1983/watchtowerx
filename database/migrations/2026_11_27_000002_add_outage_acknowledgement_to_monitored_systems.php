<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who said "I'm on it" for a site's current outage, and when. An acknowledgement
 * only counts for the outage that was running when it was made: one made before
 * the latest last_downtime_at is stale, so nothing has to be cleared on recovery.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('monitored_systems', function (Blueprint $table) {
            if (! Schema::hasColumn('monitored_systems', 'outage_acknowledged_at')) {
                $table->timestamp('outage_acknowledged_at')->nullable()->after('last_downtime_at');
            }
            if (! Schema::hasColumn('monitored_systems', 'outage_acknowledged_by')) {
                $table->foreignId('outage_acknowledged_by')->nullable()->after('outage_acknowledged_at')
                    ->constrained('users')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('monitored_systems', function (Blueprint $table) {
            $table->dropConstrainedForeignId('outage_acknowledged_by');
            $table->dropColumn('outage_acknowledged_at');
        });
    }
};
