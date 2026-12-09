<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Sound settings for the Ops Board's cron job events: on, at full volume,
 * with their built-in tone, like every other event when it was added.
 */
return new class extends Migration
{
    private const EVENT_KEYS = ['cron_failed', 'cron_recovered'];

    private const FULL_VOLUME = 100;

    public function up(): void
    {
        $existing = DB::table('alert_sound_events')->whereIn('event_key', self::EVENT_KEYS)->pluck('event_key')->all();
        $now = now();

        $rows = array_map(fn (string $key) => [
            'event_key' => $key,
            'is_enabled' => true,
            'alert_sound_id' => null,
            'volume' => self::FULL_VOLUME,
            'created_at' => $now,
            'updated_at' => $now,
        ], array_values(array_diff(self::EVENT_KEYS, $existing)));

        if ($rows !== []) {
            DB::table('alert_sound_events')->insert($rows);
        }
    }

    public function down(): void
    {
        DB::table('alert_sound_events')->whereIn('event_key', self::EVENT_KEYS)->delete();
    }
};
