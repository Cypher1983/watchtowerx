<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The production npm packages each system's BeaconX agent reports (BeaconX
 * 9.4+, `npm.packages`). One row per installed name and version (npm installs
 * several versions of a package side by side): a version that goes away gets
 * removed_at, never deleted, so a site's package history stays. The system
 * keeps the package-lock.json hash of the last list.
 * DATETIME, not TIMESTAMP: see 2026_12_07_000002_store_event_times_as_datetime.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('monitored_system_npm_packages')) {
            Schema::create('monitored_system_npm_packages', function (Blueprint $table) {
                $table->id();
                $table->foreignId('monitored_system_id')->constrained('monitored_systems')->restrictOnDelete();
                $table->string('name', 214);
                $table->string('version', 100);
                $table->dateTime('first_seen_at');
                $table->dateTime('last_seen_at');
                $table->dateTime('removed_at')->nullable();
                $table->timestamps();

                // Named: the generated names pass MySQL's 64-character limit.
                $table->index(['monitored_system_id', 'removed_at'], 'npm_packages_system_removed_index');
                $table->index(['name', 'version'], 'npm_packages_name_version_index');
            });
        }

        Schema::table('monitored_systems', function (Blueprint $table) {
            if (! Schema::hasColumn('monitored_systems', 'npm_content_hash')) {
                $table->char('npm_content_hash', 64)->nullable()->after('packages_reported_at');
            }

            if (! Schema::hasColumn('monitored_systems', 'npm_packages_reported_at')) {
                $table->dateTime('npm_packages_reported_at')->nullable()->after('npm_content_hash');
            }
        });
    }

    public function down(): void
    {
        Schema::table('monitored_systems', function (Blueprint $table) {
            $table->dropColumn(['npm_content_hash', 'npm_packages_reported_at']);
        });

        Schema::dropIfExists('monitored_system_npm_packages');
    }
};
