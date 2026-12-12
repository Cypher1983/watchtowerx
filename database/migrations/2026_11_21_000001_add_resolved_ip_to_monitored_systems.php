<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The address a system's URL resolved to at its latest HTTP check. Sites on the
 * same server share it, so their down alerts can be combined into one message.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('monitored_systems', function (Blueprint $table) {
            if (! Schema::hasColumn('monitored_systems', 'resolved_ip')) {
                $table->string('resolved_ip', 45)->nullable()->after('url');
            }
        });
    }

    public function down(): void
    {
        Schema::table('monitored_systems', function (Blueprint $table) {
            $table->dropColumn('resolved_ip');
        });
    }
};
