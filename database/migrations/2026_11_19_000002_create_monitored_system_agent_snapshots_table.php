<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Agent facts that rarely change (runtime versions, file permissions, cache /
 * database driver, connection limit) were repeated in every health log row.
 * Each distinct set of those facts per system is stored once here and health
 * logs reference it, which keeps every original payload exactly reconstructable.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('monitored_system_agent_snapshots')) {
            Schema::create('monitored_system_agent_snapshots', function (Blueprint $table) {
                $table->id();
                $table->foreignId('monitored_system_id')->constrained()->restrictOnDelete();
                $table->char('hash', 64);
                $table->json('facts');
                $table->timestamp('first_seen_at');
                $table->timestamp('last_seen_at');
                $table->timestamps();

                $table->unique(['monitored_system_id', 'hash']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('monitored_system_agent_snapshots');
    }
};
