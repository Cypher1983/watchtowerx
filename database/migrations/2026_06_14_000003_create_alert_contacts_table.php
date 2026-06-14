<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('alert_contacts')) {
            Schema::create('alert_contacts', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('email');
                $table->foreignId('monitored_system_id')
                    ->nullable()
                    ->constrained('monitored_systems')
                    ->cascadeOnDelete();
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->index(['monitored_system_id', 'is_active']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('alert_contacts');
    }
};
