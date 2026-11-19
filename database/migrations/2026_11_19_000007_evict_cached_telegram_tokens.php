<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;

/**
 * The Telegram config cache used to hold decrypted bot tokens (in the database
 * cache store, in plaintext). Tokens are now hidden from the cached arrays; this
 * evicts the old entry instead of leaving it until it is next read.
 */
return new class extends Migration
{
    public function up(): void
    {
        Cache::forget('telegram_configs');
    }

    public function down(): void
    {
        // Nothing to restore: the cache refills on the next read.
    }
};
