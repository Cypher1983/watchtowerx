<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('monitored_sites', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('url');
            $table->boolean('is_active')->default(true);
            $table->boolean('is_online')->default(true);
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamp('last_downtime_at')->nullable();
            $table->integer('consecutive_failures')->default(0);
            $table->json('response_times')->nullable(); // Store last 10 response times
            $table->timestamps();
            
            $table->unique('url');
        });
    }

    public function down()
    {
        Schema::dropIfExists('monitored_sites');
    }
};