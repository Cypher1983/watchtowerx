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
        Schema::table('isps', function (Blueprint $table) {
            // Drop the index on country_name
            $table->dropIndex(['is_active', 'country_name']);

            // Drop the country_name column
            $table->dropColumn('country_name');
        });
    }

    public function down(): void
    {
        Schema::table('isps', function (Blueprint $table) {
            // Add back the country_name column
            $table->string('country_name')->nullable()->after('country_id');

            // Recreate the index
            $table->index(['is_active', 'country_name']);
        });
    }
};
