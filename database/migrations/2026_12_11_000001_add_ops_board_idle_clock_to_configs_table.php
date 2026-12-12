<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The clock the Ops Board TV shows once the board has been quiet for a while:
 * after how many quiet minutes (null: never) and which page it shows.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('configs', function (Blueprint $table) {
            if (! Schema::hasColumn('configs', 'ops_board_idle_minutes')) {
                $table->unsignedSmallInteger('ops_board_idle_minutes')->nullable();
            }
            if (! Schema::hasColumn('configs', 'ops_board_idle_url')) {
                $table->string('ops_board_idle_url')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('configs', function (Blueprint $table) {
            $table->dropColumn(['ops_board_idle_minutes', 'ops_board_idle_url']);
        });
    }
};
