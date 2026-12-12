<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('monitored_system_beacon_errors')) {
            Schema::create('monitored_system_beacon_errors', function (Blueprint $table) {
                $table->id();
                $table->foreignId('monitored_system_id')->constrained()->cascadeOnDelete();
                $table->enum('type', ['silence', 'ingestion_failure', 'validation_failure']);
                $table->text('message')->nullable();
                $table->json('payload')->nullable();
                $table->unsignedInteger('consecutive_failures')->nullable();
                $table->dateTime('occurred_at');
                $table->dateTime('resolved_at')->nullable();
                $table->timestamps();

                $table->index(['monitored_system_id', 'occurred_at'], 'beacon_errors_system_occurred_idx');
                $table->index(['monitored_system_id', 'type', 'resolved_at'], 'beacon_errors_system_type_resolved_idx');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('monitored_system_beacon_errors');
    }
};
