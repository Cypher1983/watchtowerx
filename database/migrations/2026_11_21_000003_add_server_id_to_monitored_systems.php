<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The server a system is hosted on. Optional; removing a server only unlinks
 * its systems (their monitoring history is untouched).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('monitored_systems', function (Blueprint $table) {
            if (! Schema::hasColumn('monitored_systems', 'server_id')) {
                $table->foreignId('server_id')->nullable()->after('isp_id')->constrained('servers')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('monitored_systems', function (Blueprint $table) {
            $table->dropConstrainedForeignId('server_id');
        });
    }
};
