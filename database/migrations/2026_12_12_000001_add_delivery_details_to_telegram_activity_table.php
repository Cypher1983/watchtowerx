<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every Telegram send gets a row: the channel it went to, whether it was a
 * message or a photo, whether it was sent, failed or held (Telegram paused),
 * Telegram's error and message id, and what is needed to send it again.
 * Existing rows were all successful messages, so the defaults describe them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('telegram_activity', function (Blueprint $table) {
            $table->string('channel', 100)->nullable()->after('message_text');
            $table->string('kind', 20)->default('message')->after('channel');
            $table->string('status', 20)->default('sent')->after('kind');
            $table->text('error')->nullable()->after('status');
            $table->unsignedBigInteger('telegram_message_id')->nullable()->after('error');
            $table->string('parse_mode', 20)->nullable()->after('telegram_message_id');
            $table->boolean('disable_link_preview')->default(false)->after('parse_mode');
            $table->foreignId('resend_of_id')->nullable()->after('disable_link_preview')
                ->constrained('telegram_activity')->nullOnDelete();
            $table->index(['status', 'sent_at']);
        });
    }

    public function down(): void
    {
        Schema::table('telegram_activity', function (Blueprint $table) {
            $table->dropForeign(['resend_of_id']);
            $table->dropIndex(['status', 'sent_at']);
            $table->dropColumn([
                'channel', 'kind', 'status', 'error', 'telegram_message_id',
                'parse_mode', 'disable_link_preview', 'resend_of_id',
            ]);
        });
    }
};
