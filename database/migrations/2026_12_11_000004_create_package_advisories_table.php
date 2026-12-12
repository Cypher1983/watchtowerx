<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Security advisories Packagist lists for the Composer packages sites report.
 * Reference data refreshed in place by advisories:sync; rows are never deleted.
 * DATETIME, not TIMESTAMP: see 2026_12_07_000002_store_event_times_as_datetime.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('package_advisories')) {
            Schema::create('package_advisories', function (Blueprint $table) {
                $table->id();
                $table->string('advisory_id', 50)->unique();
                $table->string('package_name', 200)->index();
                $table->string('title', 500);
                $table->string('link', 500)->nullable();
                $table->string('cve', 50)->nullable();
                $table->text('affected_versions');
                $table->string('severity', 20)->nullable();
                $table->dateTime('reported_at')->nullable();
                $table->dateTime('fetched_at');
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('package_advisories');
    }
};
