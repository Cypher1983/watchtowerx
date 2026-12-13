<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Recurring maintenance windows: on the listed weekdays (0 = Sunday, as Carbon
 * numbers them), from starts_at (wall-clock time in the app timezone) for
 * duration_minutes. maintenance:apply opens the window on the system when one
 * is due. Soft-deleted like other resources.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('maintenance_schedules')) {
            return;
        }

        Schema::create('maintenance_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('monitored_system_id')->constrained('monitored_systems');
            $table->json('days');
            $table->time('starts_at');
            $table->unsignedSmallInteger('duration_minutes');
            $table->boolean('suppress_status_flips')->default(false);
            $table->boolean('is_active')->default(true);
            $table->string('note', 255)->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->dateTime('deleted_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('maintenance_schedules');
    }
};
