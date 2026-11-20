<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Replaces each plaintext beacon token with its SHA-256 hash (and keeps its
 * "ms_28_aT" prefix as the display hint). Agents keep working: they still send
 * the same token, which now matches by hash.
 *
 * Irreversible by design — the point is that the plaintext no longer exists.
 * Plaintext tokens are recognised by their ms_ prefix (a hex hash never has one),
 * so re-running is a no-op.
 */
return new class extends Migration
{
    private const HINT_LENGTH = 8;

    public function up(): void
    {
        DB::table('monitored_systems')
            ->where('api_token', 'like', 'ms\_%')
            ->orderBy('id')
            ->get(['id', 'api_token'])
            ->each(fn (object $system) => DB::table('monitored_systems')
                ->where('id', $system->id)
                ->update([
                    'api_token' => hash('sha256', $system->api_token),
                    'api_token_hint' => substr($system->api_token, 0, self::HINT_LENGTH),
                ]));
    }

    public function down(): void
    {
        // The plaintext tokens are gone; agents keep authenticating by hash.
    }
};
