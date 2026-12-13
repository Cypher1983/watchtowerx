<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The Telegram account a user linked from their profile. One Telegram account
 * belongs to one user at most.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedBigInteger('telegram_user_id')->nullable()->unique()->after('theme_preference');
            $table->string('telegram_username', 64)->nullable()->after('telegram_user_id');
            $table->dateTime('telegram_linked_at')->nullable()->after('telegram_username');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['telegram_user_id']);
            $table->dropColumn(['telegram_user_id', 'telegram_username', 'telegram_linked_at']);
        });
    }
};
