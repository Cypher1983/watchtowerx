<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Whether new high and critical security findings are sent to Telegram. Off at
 * first: while off, findings are only marked as seen, so turning it on never
 * sends the backlog.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('configs', function (Blueprint $table) {
            if (! Schema::hasColumn('configs', 'security_alerts')) {
                $table->boolean('security_alerts')->default(false);
            }
        });
    }

    public function down(): void
    {
        Schema::table('configs', function (Blueprint $table) {
            $table->dropColumn('security_alerts');
        });
    }
};
