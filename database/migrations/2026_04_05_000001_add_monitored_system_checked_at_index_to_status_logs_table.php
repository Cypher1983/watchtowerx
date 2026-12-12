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
        if (Schema::hasIndex('monitored_system_status_logs', 'mssl_system_checked_at_idx')) {
            return;
        }

        Schema::table('monitored_system_status_logs', function (Blueprint $table) {
            $table->index(['monitored_system_id', 'checked_at'], 'mssl_system_checked_at_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('monitored_system_status_logs', function (Blueprint $table) {
            $table->dropIndex('mssl_system_checked_at_idx');
        });
    }
};
