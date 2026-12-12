<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Addresses to copy when emailing an ISP about an outage (account manager,
 * escalation desk). A JSON list; null when there are none. Only adds.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('isps', function (Blueprint $table) {
            if (! Schema::hasColumn('isps', 'cc_emails')) {
                $table->json('cc_emails')->nullable()->after('support_phone');
            }
        });
    }

    public function down(): void
    {
        Schema::table('isps', function (Blueprint $table) {
            $table->dropColumn('cc_emails');
        });
    }
};
