<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * How many minutes an outage in this environment may go unacknowledged before
 * the people on call are paged; null: never.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('environment_alert_policies', function (Blueprint $table) {
            $table->unsignedSmallInteger('escalate_after_minutes')->nullable()->after('quiet_until');
        });
    }

    public function down(): void
    {
        Schema::table('environment_alert_policies', function (Blueprint $table) {
            $table->dropColumn('escalate_after_minutes');
        });
    }
};
