<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        if (! Schema::hasTable('monitored_system_status_logs')) {
            Schema::create('monitored_system_status_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('monitored_system_id')->constrained()->onDelete('cascade');
                $table->enum('status', ['Up', 'Down']);
                $table->dateTime('checked_at');
                $table->integer('response_time')->nullable();
                $table->integer('status_code')->nullable();
                $table->timestamps();
            });
        }
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('monitored_system_status_logs');
    }
};
