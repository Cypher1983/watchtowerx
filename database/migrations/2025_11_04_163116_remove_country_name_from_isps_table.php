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
            // Note: The index isps_is_active_country_name_index doesn't exist,
            // so we skip the index drop and only drop the column

            // Drop the country_name column (only if it exists)
            if (Schema::hasColumn('isps', 'country_name')) {
                $table->dropColumn('country_name');
            }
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
