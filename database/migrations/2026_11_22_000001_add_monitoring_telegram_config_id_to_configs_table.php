<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The Telegram channel site and server alerts go to unless a site names its own.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('configs', function (Blueprint $table) {
            if (! Schema::hasColumn('configs', 'monitoring_telegram_config_id')) {
                $table->foreignId('monitoring_telegram_config_id')
                    ->nullable()
                    ->constrained('telegram_configs')
                    ->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('configs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('monitoring_telegram_config_id');
        });
    }
};
