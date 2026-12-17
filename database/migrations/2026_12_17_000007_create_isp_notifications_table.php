<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every outage email to an ISP: who it went to, about which site or server
 * and which outage, how (drafted in someone's mail app, or later sent by
 * WatchTowerX) and what came of it. Rows are history and never deleted: the
 * ISP, site and server FKs have no ON DELETE as those are soft-deleted, and
 * a deleted user only leaves sent_by_user_id empty, as in audit_logs. DATETIME, not TIMESTAMP: see
 * 2026_12_07_000002_store_event_times_as_datetime.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('isp_notifications')) {
            return;
        }

        Schema::create('isp_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('isp_id')->constrained('isps');
            $table->foreignId('monitored_system_id')->nullable()->constrained('monitored_systems');
            $table->foreignId('server_id')->nullable()->constrained('servers');
            $table->dateTime('outage_started_at')->nullable();
            $table->string('channel', 20);
            $table->string('status', 20);
            $table->string('to_email', 255);
            $table->json('cc')->nullable();
            $table->string('subject', 255);
            $table->text('body')->nullable();
            $table->foreignId('sent_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('message_id', 255)->nullable();
            $table->string('reference', 100)->nullable();
            $table->dateTime('recovery_sent_at')->nullable();
            $table->string('error', 500)->nullable();
            $table->timestamps();

            $table->index(['isp_id', 'created_at'], 'isp_notifications_isp_created_index');
            $table->index(['monitored_system_id', 'outage_started_at'], 'isp_notifications_system_outage_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('isp_notifications');
    }
};
