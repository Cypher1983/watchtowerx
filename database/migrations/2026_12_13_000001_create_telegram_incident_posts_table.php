<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The Telegram post of a site's outage: reminders reply to it and the recovery
 * edits it, so one outage reads as one thread in the channel. Restricts
 * deletes, like every other per-system history table. The times are nullable
 * so MariaDB does not give them an ON UPDATE default.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('telegram_incident_posts')) {
            Schema::create('telegram_incident_posts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('monitored_system_id')->constrained('monitored_systems')->restrictOnDelete();
                $table->string('channel', 100);
                $table->unsignedBigInteger('telegram_message_id');
                $table->foreignId('telegram_activity_id')->nullable()->constrained('telegram_activity')->nullOnDelete();
                $table->timestamp('down_at')->nullable();
                $table->timestamp('closed_at')->nullable();
                $table->timestamps();

                $table->index(['monitored_system_id', 'closed_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('telegram_incident_posts');
    }
};
