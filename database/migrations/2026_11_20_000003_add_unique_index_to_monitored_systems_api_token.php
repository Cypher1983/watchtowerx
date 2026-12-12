<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every beacon looks its system up by token hash; the index makes that a single
 * read instead of a table scan, and guarantees a token maps to one system.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasIndex('monitored_systems', ['api_token'], 'unique')) {
            return;
        }

        Schema::table('monitored_systems', function (Blueprint $table) {
            $table->unique('api_token');
        });
    }

    public function down(): void
    {
        Schema::table('monitored_systems', function (Blueprint $table) {
            $table->dropUnique(['api_token']);
        });
    }
};
