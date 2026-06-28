<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('email_routing_rules')) {
            return;
        }
        Schema::create('email_routing_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('email_mailbox_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->unsignedSmallInteger('priority')->default(0); // lower = checked first
            // Match conditions — all nullable means match every message
            $table->string('subject_contains')->nullable();
            $table->string('subject_regex')->nullable();
            $table->string('from_contains')->nullable(); // partial match on address or display name
            $table->string('from_regex')->nullable();
            $table->enum('match_mode', ['all', 'any'])->default('all');
            // Output
            $table->foreignId('telegram_config_id')->nullable()->constrained()->nullOnDelete();
            $table->string('header_text')->nullable(); // prepended as bold line, e.g. "Hard Barrier and Resource Allocation"
            $table->text('message_template');           // {field_name} placeholders
            $table->boolean('stop_processing')->default(true); // stop after first match
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_routing_rules');
    }
};
