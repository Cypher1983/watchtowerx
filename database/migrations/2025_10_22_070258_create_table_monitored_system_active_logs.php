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
        Schema::create('monitored_system_active_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('monitored_system_id');
            $table->timestamp('changed_at');
            $table->boolean('is_active');
            $table->timestamps();
            
            $table->foreign('monitored_system_id')->references('id')->on('monitored_systems')->onDelete('cascade');
            $table->index(['monitored_system_id', 'changed_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('monitored_system_active_logs');
    }
};
