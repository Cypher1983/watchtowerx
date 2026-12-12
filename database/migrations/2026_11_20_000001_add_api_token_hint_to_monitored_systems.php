<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Beacon tokens are stored hashed, so the recognisable start of each token
 * ("ms_28_aT") is kept separately for display.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('monitored_systems', function (Blueprint $table) {
            if (! Schema::hasColumn('monitored_systems', 'api_token_hint')) {
                $table->string('api_token_hint', 16)->nullable()->after('api_token');
            }
        });
    }

    public function down(): void
    {
        Schema::table('monitored_systems', function (Blueprint $table) {
            $table->dropColumn('api_token_hint');
        });
    }
};
