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
        Schema::create('monitored_systems', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->enum('type', ['Website', 'Email']);
            $table->string('url')->nullable();
            $table->enum('status', ['Up', 'Down', 'Warning'])->default('Up');
            $table->decimal('uptime_30d', 5, 2)->nullable();
            $table->dateTime('last_checked')->nullable();
            $table->string('notes')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('monitored_systems');
    }
};
