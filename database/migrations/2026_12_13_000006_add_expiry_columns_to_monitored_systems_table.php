<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What the daily expiry:check last found for a site's TLS certificate and its
 * domain's registration, and the warning threshold (days) last alerted for each,
 * so a warning goes out once per threshold. DATETIME, not TIMESTAMP: see
 * 2026_12_07_000002_store_event_times_as_datetime.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('monitored_systems', function (Blueprint $table) {
            $table->dateTime('ssl_expires_at')->nullable();
            $table->string('ssl_issuer', 255)->nullable();
            $table->string('ssl_error', 255)->nullable();
            $table->dateTime('ssl_checked_at')->nullable();
            $table->unsignedSmallInteger('ssl_alerted_days')->nullable();
            $table->dateTime('domain_expires_at')->nullable();
            $table->string('domain_error', 255)->nullable();
            $table->dateTime('domain_checked_at')->nullable();
            $table->unsignedSmallInteger('domain_alerted_days')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('monitored_systems', function (Blueprint $table) {
            $table->dropColumn([
                'ssl_expires_at', 'ssl_issuer', 'ssl_error', 'ssl_checked_at', 'ssl_alerted_days',
                'domain_expires_at', 'domain_error', 'domain_checked_at', 'domain_alerted_days',
            ]);
        });
    }
};
