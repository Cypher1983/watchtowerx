<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('monitored_systems', function (Blueprint $table) {
            if (! Schema::hasColumn('monitored_systems', 'maintenance_starts_at')) {
                $table->timestamp('maintenance_starts_at')->nullable()->after('last_beacon_at');
            }
            if (! Schema::hasColumn('monitored_systems', 'maintenance_ends_at')) {
                $table->timestamp('maintenance_ends_at')->nullable()->after('maintenance_starts_at');
            }
            if (! Schema::hasColumn('monitored_systems', 'maintenance_suppress_alerts')) {
                $table->boolean('maintenance_suppress_alerts')->default(true)->after('maintenance_ends_at');
            }
            if (! Schema::hasColumn('monitored_systems', 'maintenance_suppress_status_flips')) {
                $table->boolean('maintenance_suppress_status_flips')->default(false)->after('maintenance_suppress_alerts');
            }
        });
    }

    public function down(): void
    {
        Schema::table('monitored_systems', function (Blueprint $table) {
            $table->dropColumn([
                'maintenance_starts_at',
                'maintenance_ends_at',
                'maintenance_suppress_alerts',
                'maintenance_suppress_status_flips',
            ]);
        });
    }
};
