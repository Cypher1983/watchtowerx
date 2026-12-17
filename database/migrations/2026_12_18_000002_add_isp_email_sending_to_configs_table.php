<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Whether WatchTowerX itself sends outage emails to ISPs. Off at first: until
 * the sending domain's SPF, DKIM and DMARC are in place, the Email ISP link
 * keeps opening a draft in the user's own mail app.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('configs', function (Blueprint $table) {
            if (! Schema::hasColumn('configs', 'isp_email_sending')) {
                $table->boolean('isp_email_sending')->default(false);
            }
        });
    }

    public function down(): void
    {
        Schema::table('configs', function (Blueprint $table) {
            $table->dropColumn('isp_email_sending');
        });
    }
};
