<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Only 'silence' rows describe a state that opens and later resolves.
 * ingestion_failure / validation_failure rows are point-in-time events, but
 * were written with resolved_at NULL and so looked permanently open (238 on
 * prod). Mark each event resolved at the moment it occurred.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('monitored_system_beacon_errors')
            ->where('type', '!=', 'silence')
            ->whereNull('resolved_at')
            ->select(['id', 'occurred_at'])
            ->chunkById(500, function ($events) {
                foreach ($events as $event) {
                    DB::table('monitored_system_beacon_errors')
                        ->where('id', $event->id)
                        ->update(['resolved_at' => $event->occurred_at]);
                }
            });
    }

    public function down(): void
    {
        // Irreversible: events resolved here cannot be told apart from ones written resolved.
    }
};
