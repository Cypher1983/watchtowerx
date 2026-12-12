<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('errors')) {
            Schema::create('errors', function (Blueprint $table) {
                $table->id();
                $table->foreignId('system_id')->constrained('monitored_systems')->onDelete('cascade');
                $table->string('error_code')->nullable();
                $table->string('error_type')->nullable(); // e.g. Database, Network, Application
                $table->text('error_message');
                $table->timestamp('occurred_at');
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('errors');
    }
};
