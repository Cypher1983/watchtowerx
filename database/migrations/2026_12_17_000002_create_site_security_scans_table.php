<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per site per security scan: what its https endpoint negotiates.
 * Rows are history and never deleted; the FK has no ON DELETE because sites
 * are soft-deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('site_security_scans')) {
            return;
        }

        Schema::create('site_security_scans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('monitored_system_id')->constrained('monitored_systems');
            $table->dateTime('scanned_at');
            $table->string('host', 255);
            $table->string('address', 45)->nullable();
            $table->string('tls_protocol', 20)->nullable();
            $table->string('tls_cipher', 100)->nullable();
            $table->unsignedSmallInteger('cipher_bits')->nullable();
            $table->string('key_type', 10)->nullable();
            $table->unsignedSmallInteger('key_bits')->nullable();
            $table->boolean('chain_valid')->nullable();
            $table->string('chain_error', 255)->nullable();
            $table->json('legacy_protocols')->nullable();
            $table->string('error', 255)->nullable();
            $table->timestamps();

            $table->index(['monitored_system_id', 'scanned_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_security_scans');
    }
};
