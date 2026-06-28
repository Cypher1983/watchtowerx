<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('email_field_extractions')) {
            return;
        }
        Schema::create('email_field_extractions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('email_routing_rule_id')->constrained()->cascadeOnDelete();
            $table->string('field_name');   // referenced as {field_name} in message_template
            $table->enum('source', ['html_body', 'text_body', 'subject', 'from_email', 'headers']);
            $table->enum('extraction_type', ['xpath', 'regex', 'css_selector', 'full_text', 'first_link']);
            $table->text('pattern')->nullable();                  // XPath expression, regex, or CSS selector
            $table->string('attribute')->nullable();              // for css_selector: 'href', 'src', or null for inner text
            $table->unsignedSmallInteger('max_length')->nullable(); // truncate after N chars (e.g. 4000 for Telegram limit)
            $table->string('fallback')->default('N/A');
            $table->unsignedSmallInteger('priority')->default(0); // for same field_name: try in order, use first non-empty
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_field_extractions');
    }
};
