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
            $table->foreignId('telegram_config_id')
                ->nullable()
                ->after('db_type')
                ->constrained('telegram_configs')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('monitored_systems', function (Blueprint $table) {
            $table->dropForeignIdFor(\App\Models\TelegramConfig::class);
            $table->dropColumn('telegram_config_id');
        });
    }
};
