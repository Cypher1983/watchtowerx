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
        Schema::table('monitored_systems', function (Blueprint $table) {
            // Drop the host column
            if (Schema::hasColumn('monitored_systems', 'host')) {
                $table->dropColumn('host');
            }

            // Add ISP relationship
            if (! Schema::hasColumn('monitored_systems', 'isp_id')) {
                $table->foreignId('isp_id')->nullable()->constrained('isps')->onDelete('set null')->after('response_times');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('monitored_systems', function (Blueprint $table) {
            // Drop the ISP relationship
            $table->dropForeign(['isp_id']);
            $table->dropColumn('isp_id');

            // Restore the host column
            $table->string('host')->nullable()->after('response_times');
        });
    }
};
