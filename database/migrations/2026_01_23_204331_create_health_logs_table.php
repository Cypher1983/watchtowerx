<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. Never drops an existing table: health_logs holds
     * monitoring history, so a re-run must leave it untouched.
     */
    public function up(): void
    {
        if (Schema::hasTable('health_logs')) {
            return;
        }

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
