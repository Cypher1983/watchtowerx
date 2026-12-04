<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Where Resolv lives, the integration key WatchTowerX calls it with, and the
 * switch that turns the integration on. The key is stored encrypted, so it
 * needs a text column: the ciphertext is far longer than the key itself.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('configs', function (Blueprint $table) {
            $table->boolean('resolv_integration')->default(false);
            $table->string('resolv_base_url')->nullable();
            $table->text('resolv_api_key')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('configs', function (Blueprint $table) {
            $table->dropColumn(['resolv_integration', 'resolv_base_url', 'resolv_api_key']);
        });
    }
};
