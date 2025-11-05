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
            if (Schema::hasColumn('monitored_systems', 'host')) {
                $table->dropColumn('host');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('monitored_systems', function (Blueprint $table) {
            if (!Schema::hasColumn('monitored_systems', 'host')) {
                $table->string('host')->nullable()->after('response_times');
            }
        });
    }
};
