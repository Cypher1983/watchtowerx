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
        if (!Schema::hasTable('countries')) {
            Schema::create('countries', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('code', 3)->unique(); // ISO 3166-1 alpha-2 code
                $table->string('code_alpha3', 3)->nullable()->unique(); // ISO 3166-1 alpha-3 code
                $table->string('phone_code', 5)->nullable(); // International dialing code
                $table->string('currency_code', 3)->nullable(); // ISO 4217 currency code
                $table->string('currency_symbol', 10)->nullable();
                $table->string('flag', 10)->nullable(); // Emoji flag
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->softDeletes();

                // Indexes
                $table->index(['is_active']);
                $table->index('code');
                $table->index('phone_code');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('countries');
    }
};
