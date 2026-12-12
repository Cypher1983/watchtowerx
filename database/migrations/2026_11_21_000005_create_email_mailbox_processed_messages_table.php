<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Messages a mailbox has already handled. Mailboxes that leave messages unseen
 * (mark_as_seen off) check this so a message is only forwarded once.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('email_mailbox_processed_messages')) {
            Schema::create('email_mailbox_processed_messages', function (Blueprint $table) {
                $table->id();
                $table->foreignId('email_mailbox_id')->constrained('email_mailboxes')->cascadeOnDelete();
                // sha256 of the Message-ID header, else of the folder and IMAP UID.
                $table->char('message_key', 64);
                $table->timestamp('processed_at');

                $table->unique(['email_mailbox_id', 'message_key'], 'mailbox_processed_message_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('email_mailbox_processed_messages');
    }
};
