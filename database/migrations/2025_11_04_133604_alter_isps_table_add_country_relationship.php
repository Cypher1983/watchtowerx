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
        // Skip if columns already exist (table was pre-populated)
        if (Schema::hasColumn('isps', 'country_id') && Schema::hasColumn('isps', 'country_name')) {
            return;
        }

        Schema::table('isps', function (Blueprint $table) {
            // Add new country_id foreign key column
            if (! Schema::hasColumn('isps', 'country_id')) {
                $table->foreignId('country_id')->nullable()->after('code')->constrained('countries')->onDelete('set null');
            }

            // Add country_name string column
            if (! Schema::hasColumn('isps', 'country_name')) {
                $table->string('country_name')->nullable()->after('country_id');
            }

            // Create the new index (only if it doesn't exist)
            if (! Schema::hasIndex('isps', 'isps_is_active_country_name_index') && Schema::hasColumn('isps', 'is_active') && Schema::hasColumn('isps', 'country_name')) {
                $table->index(['is_active', 'country_name']);
            }
        });

        // Checked only now: inside the closure above, country_id does not exist yet on a fresh database.
        if (! Schema::hasIndex('isps', 'isps_country_id_is_active_index')) {
            Schema::table('isps', function (Blueprint $table) {
                $table->index(['country_id', 'is_active']);
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('isps', function (Blueprint $table) {
            // Drop new indexes and foreign key
            $table->dropIndex(['country_id', 'is_active']);
            $table->dropIndex(['is_active', 'country_name']);
            $table->dropForeign(['country_id']);

            // Drop the new columns
            $table->dropColumn(['country_id', 'country_name']);
        });
    }
};
