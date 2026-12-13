<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Security findings: one row per site or server, source and fingerprint,
 * kept as history. A finding that goes away is resolved, not deleted, and the
 * same row reopens if it comes back. No foreign key: the subject is a site or
 * a server (subject_type 'site' or 'server'), and both are soft-deleted.
 * DATETIME, not TIMESTAMP: see 2026_12_07_000002_store_event_times_as_datetime.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('security_findings')) {
            return;
        }

        Schema::create('security_findings', function (Blueprint $table) {
            $table->id();
            $table->string('subject_type', 20);
            $table->unsignedBigInteger('subject_id');
            $table->string('source', 50);
            $table->string('fingerprint', 191);
            $table->string('severity', 10);
            $table->string('title', 255);
            $table->text('recommendation')->nullable();
            $table->json('details')->nullable();
            $table->dateTime('first_seen_at');
            $table->dateTime('last_seen_at');
            $table->dateTime('resolved_at')->nullable();
            $table->unsignedInteger('reopened_count')->default(0);
            $table->dateTime('alerted_at')->nullable();
            $table->timestamps();

            $table->unique(['subject_type', 'subject_id', 'source', 'fingerprint'], 'security_findings_subject_source_fingerprint_unique');
            $table->index(['source', 'resolved_at']);
            $table->index(['resolved_at', 'severity']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('security_findings');
    }
};
