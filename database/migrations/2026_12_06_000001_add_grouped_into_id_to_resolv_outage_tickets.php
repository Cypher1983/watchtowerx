<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An outage that began within minutes of another on the same server joins that
 * outage's Resolv ticket instead of opening its own: grouped_into_id points at
 * the outage whose ticket it joined. Null for an outage with its own ticket.
 * Restricts deletes, like the rest of the table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('resolv_outage_tickets', function (Blueprint $table) {
            if (! Schema::hasColumn('resolv_outage_tickets', 'grouped_into_id')) {
                $table->foreignId('grouped_into_id')->nullable()->after('monitored_system_id')
                    ->constrained('resolv_outage_tickets')->restrictOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('resolv_outage_tickets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('grouped_into_id');
        });
    }
};
