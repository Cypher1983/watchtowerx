<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasIndex('health_logs', 'hl_system_created_at_idx')) {
            Schema::table('health_logs', function (Blueprint $table) {
                $table->index(['monitored_system_id', 'created_at'], 'hl_system_created_at_idx');
            });
        }

        if (! Schema::hasIndex('errors', 'err_system_occurred_at_idx')) {
            Schema::table('errors', function (Blueprint $table) {
                $table->index(['system_id', 'occurred_at'], 'err_system_occurred_at_idx');
            });
        }

        if (! Schema::hasIndex('telegram_activity', 'ta_sent_at_idx')) {
            Schema::table('telegram_activity', function (Blueprint $table) {
                $table->index('sent_at', 'ta_sent_at_idx');
            });
        }

        if (! Schema::hasIndex('alerts', 'alerts_system_id_idx')) {
            Schema::table('alerts', function (Blueprint $table) {
                $table->index('system_id', 'alerts_system_id_idx');
            });
        }

        if (! Schema::hasIndex('uptime_logs', 'ul_system_id_idx')) {
            Schema::table('uptime_logs', function (Blueprint $table) {
                $table->index('system_id', 'ul_system_id_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::table('health_logs', function (Blueprint $table) {
            $table->dropIndex('hl_system_created_at_idx');
        });

        Schema::table('errors', function (Blueprint $table) {
            $table->dropIndex('err_system_occurred_at_idx');
        });

        Schema::table('telegram_activity', function (Blueprint $table) {
            $table->dropIndex('ta_sent_at_idx');
        });

        Schema::table('alerts', function (Blueprint $table) {
            $table->dropIndex('alerts_system_id_idx');
        });

        Schema::table('uptime_logs', function (Blueprint $table) {
            $table->dropIndex('ul_system_id_idx');
        });
    }
};
