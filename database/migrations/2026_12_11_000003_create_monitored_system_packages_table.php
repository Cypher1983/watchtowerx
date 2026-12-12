<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The Composer packages each system's BeaconX agent reports (BeaconX 9.3+,
 * `composer.packages`). One row per installed version: a version that goes away
 * gets removed_at, never deleted, so a site's package history stays. The
 * system keeps the composer.lock content hash of the last list.
 * DATETIME, not TIMESTAMP: see 2026_12_07_000002_store_event_times_as_datetime.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('monitored_system_packages')) {
            Schema::create('monitored_system_packages', function (Blueprint $table) {
                $table->id();
                $table->foreignId('monitored_system_id')->constrained('monitored_systems')->restrictOnDelete();
                $table->string('name', 200);
                $table->string('version', 100);
                $table->dateTime('first_seen_at');
                $table->dateTime('last_seen_at');
                $table->dateTime('removed_at')->nullable();
                $table->timestamps();

                $table->index(['monitored_system_id', 'removed_at']);
                $table->index('name');
            });
        }

        Schema::table('monitored_systems', function (Blueprint $table) {
            if (! Schema::hasColumn('monitored_systems', 'composer_content_hash')) {
                $table->char('composer_content_hash', 32)->nullable()->after('reported_hostname');
            }
            if (! Schema::hasColumn('monitored_systems', 'packages_reported_at')) {
                $table->dateTime('packages_reported_at')->nullable()->after('composer_content_hash');
            }
        });
    }

    public function down(): void
    {
        Schema::table('monitored_systems', function (Blueprint $table) {
            $table->dropColumn(['composer_content_hash', 'packages_reported_at']);
        });

        Schema::dropIfExists('monitored_system_packages');
    }
};
