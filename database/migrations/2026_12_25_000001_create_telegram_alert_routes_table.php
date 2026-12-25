<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The Telegram channel each type of alert goes to, for every environment
 * ('all') or one. No row, or one with neither a channel nor is_off, keeps the
 * default; deleting a channel puts its routes back on it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('telegram_alert_routes')) {
            return;
        }

        Schema::create('telegram_alert_routes', function (Blueprint $table) {
            $table->id();
            $table->string('alert_type', 40);
            // Not null, so the unique index also covers the row for every environment.
            $table->string('environment', 20)->default('all');
            $table->foreignId('telegram_config_id')->nullable()->constrained('telegram_configs')->nullOnDelete();
            $table->boolean('is_off')->default(false);
            $table->timestamps();

            $table->unique(['alert_type', 'environment']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telegram_alert_routes');
    }
};
