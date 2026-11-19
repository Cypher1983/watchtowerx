<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. Widens the column in place: dropping and re-adding it
     * would wipe every beacon token and lock all agents out.
     */
    public function up(): void
    {
        Schema::table('monitored_systems', function (Blueprint $table) {
            $table->string('api_token', 255)->nullable()->change();
        });
    }

    /**
     * Reverse the migrations. Under MySQL strict mode this fails rather than
     * truncating tokens longer than 64 characters.
     */
    public function down(): void
    {
        Schema::table('monitored_systems', function (Blueprint $table) {
            $table->string('api_token', 64)->nullable()->change();
        });
    }
};
