<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * When a channel's bot was last pointed at our webhook. Profile linking uses
 * the bot of the active channel connected last.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('telegram_configs', function (Blueprint $table) {
            $table->dateTime('webhook_connected_at')->nullable()->after('is_active');
        });
    }

    public function down(): void
    {
        Schema::table('telegram_configs', function (Blueprint $table) {
            $table->dropColumn('webhook_connected_at');
        });
    }
};
