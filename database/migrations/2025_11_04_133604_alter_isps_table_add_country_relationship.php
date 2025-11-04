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
            // Rename existing country column to preserve data
            $table->renameColumn('country', 'country_name');

            // Add new country_id foreign key column
            $table->foreignId('country_id')->nullable()->after('code')->constrained('countries')->onDelete('set null');

            // Drop old index and create new ones
            $table->dropIndex(['is_active', 'country']);
            $table->index(['is_active', 'country_name']);
            $table->index(['country_id', 'is_active']);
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

            // Drop the new country_id column
            $table->dropColumn('country_id');

            // Rename country_name back to country
            $table->renameColumn('country_name', 'country');

            // Recreate original index
            $table->index(['is_active', 'country']);
        });
    }
};
