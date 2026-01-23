<?php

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
        // database/migrations/xxxx_create_health_logs_table.php
        Schema::dropIfExists('health_logs');
        Schema::create('health_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('monitored_system_id')->constrained();

            // Core columns for quick alerts/sorting
            $table->float('cpu_usage');
            $table->float('ram_usage');
            $table->float('disk_usage');
            $table->string('status');

            // Everything else goes here
            $table->json('meta_data');

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('health_logs');
    }
};