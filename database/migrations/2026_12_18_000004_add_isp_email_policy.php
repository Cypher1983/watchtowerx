<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * When WatchTowerX emails an ISP about an outage by itself: each ISP's policy
 * (manual, the default, or automatic once the outage has lasted
 * outage_email_after_minutes; null: the default wait) and, per environment,
 * whether its sites may be emailed about automatically at all (off to start).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('isps', 'outage_email_policy')) {
            Schema::table('isps', function (Blueprint $table) {
                $table->string('outage_email_policy', 20)->default('manual')->after('cc_emails');
                $table->unsignedSmallInteger('outage_email_after_minutes')->nullable()->after('outage_email_policy');
            });
        }

        if (! Schema::hasColumn('environment_alert_policies', 'isp_email')) {
            Schema::table('environment_alert_policies', function (Blueprint $table) {
                $table->boolean('isp_email')->default(false)->after('sound');
            });
        }
    }

    public function down(): void
    {
        Schema::table('environment_alert_policies', function (Blueprint $table) {
            $table->dropColumn('isp_email');
        });

        Schema::table('isps', function (Blueprint $table) {
            $table->dropColumn(['outage_email_policy', 'outage_email_after_minutes']);
        });
    }
};
