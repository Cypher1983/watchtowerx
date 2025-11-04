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
            // Add new country_id foreign key column
            $table->foreignId('country_id')->nullable()->after('code')->constrained('countries')->onDelete('set null');

            // Add country_name string column
            $table->string('country_name')->nullable()->after('country_id');

            // Create new indexes
            $table->index(['country_id', 'is_active']);
            $table->index(['is_active', 'country_name']);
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
