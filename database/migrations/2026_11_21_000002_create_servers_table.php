<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Servers the monitored systems are hosted on: identity, hosting, specs, tech
 * stack and lifecycle. Soft-deleted like the other resource tables.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('servers')) {
            Schema::create('servers', function (Blueprint $table) {
                $table->id();

                // Identity & access
                $table->string('name')->unique();
                $table->string('hostname')->nullable();
                $table->json('ip_addresses')->nullable();
                $table->string('env_type', 20)->nullable();
                $table->boolean('is_active')->default(true);
                $table->text('notes')->nullable();

                // Hosting
                $table->foreignId('isp_id')->nullable()->constrained('isps')->nullOnDelete();
                $table->string('location')->nullable();
                $table->string('plan_reference')->nullable();
                $table->decimal('monthly_cost', 10, 2)->nullable();

                // Specs
                $table->unsignedSmallInteger('cpu_cores')->nullable();
                $table->unsignedInteger('ram_gb')->nullable();
                $table->unsignedInteger('disk_gb')->nullable();
                $table->string('os')->nullable();
                $table->string('os_version')->nullable();

                // Tech stack
                $table->string('web_server')->nullable();
                $table->string('php_version')->nullable();
                $table->string('database')->nullable();
                $table->text('tech_notes')->nullable();

                // Ownership & lifecycle
                $table->string('owner')->nullable();
                $table->string('owner_contact')->nullable();
                $table->date('purchased_at')->nullable();
                $table->date('renewal_at')->nullable();
                $table->date('end_of_life_at')->nullable();

                $table->timestamps();
                $table->softDeletes();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('servers');
    }
};
