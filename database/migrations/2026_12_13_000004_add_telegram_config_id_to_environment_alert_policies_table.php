<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The Telegram channel an environment's alerts go to, e.g. Staging to a dev
 * channel. Null keeps the monitoring alerts channel; a system's own channel
 * still comes first. Deleting the channel puts the environment back on null.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('environment_alert_policies', function (Blueprint $table) {
            $table->foreignId('telegram_config_id')->nullable()->after('sound')
                ->constrained('telegram_configs')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('environment_alert_policies', function (Blueprint $table) {
            $table->dropConstrainedForeignId('telegram_config_id');
        });
    }
};
