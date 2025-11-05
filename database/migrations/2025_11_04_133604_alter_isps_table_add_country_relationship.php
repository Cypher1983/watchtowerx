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
            if (!Schema::hasColumn('isps', 'country_id')) {
                $table->foreignId('country_id')->nullable()->after('code')->constrained('countries')->onDelete('set null');
            }

            // Add country_name string column
            if (!Schema::hasColumn('isps', 'country_name')) {
                $table->string('country_name')->nullable()->after('country_id');
            }

            // Create new indexes (only if they don't exist)
            // Note: Laravel doesn't have a built-in way to check for existing indexes,
            // so we'll wrap in try-catch to handle duplicates gracefully
            try {
                if (Schema::hasColumn('isps', 'country_id') && Schema::hasColumn('isps', 'is_active')) {
                    $table->index(['country_id', 'is_active']);
                }
            } catch (\Exception $e) {
                // Index might already exist, continue
            }

            try {
                if (Schema::hasColumn('isps', 'is_active') && Schema::hasColumn('isps', 'country_name')) {
                    $table->index(['is_active', 'country_name']);
                }
            } catch (\Exception $e) {
                // Index might already exist, continue
            }
        });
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
