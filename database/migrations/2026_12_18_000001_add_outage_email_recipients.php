<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who else an ISP's outage email copies: our own alert contacts picked per
 * ISP (alert_contact_isp_outage_cc, settings, so it follows a contact or
 * ISP being deleted) and extra addresses per site (isp_cc_emails, such as
 * the client's contact).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('alert_contact_isp_outage_cc')) {
            Schema::create('alert_contact_isp_outage_cc', function (Blueprint $table) {
                $table->foreignId('alert_contact_id')->constrained('alert_contacts')->cascadeOnDelete();
                $table->foreignId('isp_id')->constrained('isps')->cascadeOnDelete();
                $table->primary(['alert_contact_id', 'isp_id']);
            });
        }

        if (! Schema::hasColumn('monitored_systems', 'isp_cc_emails')) {
            Schema::table('monitored_systems', function (Blueprint $table) {
                $table->json('isp_cc_emails')->nullable()->after('isp_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('monitored_systems', 'isp_cc_emails')) {
            Schema::table('monitored_systems', function (Blueprint $table) {
                $table->dropColumn('isp_cc_emails');
            });
        }

        Schema::dropIfExists('alert_contact_isp_outage_cc');
    }
};
