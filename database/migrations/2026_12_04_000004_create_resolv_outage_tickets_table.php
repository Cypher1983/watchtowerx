<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per confirmed outage of a system linked to Resolv: the ticket opened
 * for it and whether the recovery was posted. Its id is the external_ref Resolv
 * deduplicates on, so a retried job never opens a second ticket. Restricts
 * deletes, like every other per-system history table.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('resolv_outage_tickets')) {
            Schema::create('resolv_outage_tickets', function (Blueprint $table) {
                $table->id();
                $table->foreignId('monitored_system_id')->constrained('monitored_systems')->restrictOnDelete();
                $table->string('application_slug', 100);
                $table->string('status', 20)->default('pending');
                $table->timestamp('down_at');
                $table->timestamp('recovered_at')->nullable();
                $table->string('reference_id', 40)->nullable();
                $table->string('ticket_url')->nullable();
                $table->timestamp('opened_at')->nullable();
                $table->text('last_error')->nullable();
                $table->timestamp('recovery_posted_at')->nullable();
                $table->text('recovery_error')->nullable();
                $table->timestamps();

                $table->index(['monitored_system_id', 'recovered_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('resolv_outage_tickets');
    }
};
