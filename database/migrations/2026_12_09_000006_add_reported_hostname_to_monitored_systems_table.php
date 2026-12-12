<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The hostname a system's BeaconX agent last reported (meta.hostname), so a
 * server's page can suggest the unassigned systems that run on it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('monitored_systems', 'reported_hostname')) {
            return;
        }

        Schema::table('monitored_systems', function (Blueprint $table) {
            $table->string('reported_hostname', 255)->nullable()->after('server_id');
            $table->index('reported_hostname');
        });
    }

    public function down(): void
    {
        Schema::table('monitored_systems', function (Blueprint $table) {
            $table->dropIndex(['reported_hostname']);
            $table->dropColumn('reported_hostname');
        });
    }
};
