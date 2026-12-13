<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An environment's quiet hours, as wall-clock times in the app's timezone
 * (from 22:00 until 06:00 crosses midnight). During them its Telegram alerts
 * still arrive, without a notification sound, except a first down alert.
 * Both null: no quiet hours.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('environment_alert_policies', function (Blueprint $table) {
            $table->time('quiet_from')->nullable()->after('telegram_config_id');
            $table->time('quiet_until')->nullable()->after('quiet_from');
        });
    }

    public function down(): void
    {
        Schema::table('environment_alert_policies', function (Blueprint $table) {
            $table->dropColumn(['quiet_from', 'quiet_until']);
        });
    }
};
