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
            $table->string('host')->nullable()->after('response_times');
            $table->enum('env_type', ['Production', 'Staging', 'Development'])->nullable()->after('host');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('monitored_systems', function (Blueprint $table) {
            $table->dropColumn('host');
            $table->dropColumn('env_type');
        });
    }
};
