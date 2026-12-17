<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Security advisories OSV.dev lists for the npm packages sites report, and
 * which installed name and version each affects. OSV matches versions itself,
 * so a match is its answer for one exact version; one it no longer gives gets
 * unmatched_at. Reference data refreshed in place by advisories:sync; rows
 * are never deleted.
 * DATETIME, not TIMESTAMP: see 2026_12_07_000002_store_event_times_as_datetime.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('npm_advisories')) {
            Schema::create('npm_advisories', function (Blueprint $table) {
                $table->id();
                $table->string('advisory_id', 50)->unique();
                $table->string('title', 500);
                $table->string('link', 500)->nullable();
                $table->string('cve', 50)->nullable();
                $table->string('severity', 20)->nullable();
                $table->dateTime('published_at')->nullable();
                $table->dateTime('withdrawn_at')->nullable();
                $table->dateTime('fetched_at');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('npm_advisory_matches')) {
            Schema::create('npm_advisory_matches', function (Blueprint $table) {
                $table->id();
                $table->foreignId('npm_advisory_id')->constrained('npm_advisories')->restrictOnDelete();
                $table->string('package_name', 214);
                $table->string('version', 100);
                $table->dateTime('first_matched_at');
                $table->dateTime('last_matched_at');
                $table->dateTime('unmatched_at')->nullable();
                $table->timestamps();

                $table->unique(['npm_advisory_id', 'package_name', 'version'], 'npm_advisory_matches_advisory_package_unique');
                $table->index(['package_name', 'version'], 'npm_advisory_matches_package_index');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('npm_advisory_matches');
        Schema::dropIfExists('npm_advisories');
    }
};
