<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('monitored_systems')) {
            Schema::create('monitored_systems', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('url');
                $table->enum('type', ['Website', 'Email']);
                $table->enum('status', ['Up', 'Down', 'Warning'])->default('Up');
                $table->decimal('uptime_30d', 5, 2)->nullable();
                $table->string('notes', 255)->nullable();
                $table->boolean('is_active')->default(true);
                $table->boolean('is_online')->default(true);
                $table->timestamp('last_checked_at')->nullable()->default(null);
                $table->timestamp('last_downtime_at')->nullable()->default(null);
                $table->integer('consecutive_failures')->default(0);
                $table->json('response_times')->nullable();
                $table->timestamps();
                $table->unique('url', 'monitored_systems_url_unique');
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('monitored_systems');
    }
};
