<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('monitored_system_status_logs', function (Blueprint $table) {
            if (! Schema::hasColumn('monitored_system_status_logs', 'source')) {
                $table->enum('source', ['http', 'beacon'])->nullable()->after('status_code');
            }
        });
    }

    public function down(): void
    {
        Schema::table('monitored_system_status_logs', function (Blueprint $table) {
            $table->dropColumn('source');
        });
    }
};
