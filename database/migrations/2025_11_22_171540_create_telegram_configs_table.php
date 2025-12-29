<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {

        if (!Schema::hasTable('telegram_configs')) {
            Schema::create('telegram_configs', function (Blueprint $table) {
                $table->id();
                $table->string('name')->unique(); // 'support', 'sanral', 'sasol'
                $table->text('bot_token'); // Encrypted
                $table->string('chat_id');
                $table->string('description')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('telegram_configs');
    }
};
