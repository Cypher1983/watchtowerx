<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The Ops Board TV's alert sounds: a library of uploaded sound files, and
 * for each kind of event whether it sounds, which sound (none = the built-in
 * tone) and how loud. Every event starts on, at full volume, with its tone,
 * as the screens play today.
 */
return new class extends Migration
{
    /** As AlertSoundEvent::KEYS when this ran; the model's list may grow later. */
    private const EVENT_KEYS = [
        'outage', 'beacon_silent', 'failed_build', 'ticket_urgent', 'ticket_opened',
        'recovered', 'beacon_back', 'deploy', 'release', 'merge', 'push',
    ];

    private const FULL_VOLUME = 100;

    public function up(): void
    {
        if (! Schema::hasTable('alert_sounds')) {
            Schema::create('alert_sounds', function (Blueprint $table) {
                $table->id();
                $table->string('name', 100);
                $table->string('path', 255);
                $table->string('mime_type', 100);
                $table->unsignedInteger('size_bytes');
                $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (! Schema::hasTable('alert_sound_events')) {
            Schema::create('alert_sound_events', function (Blueprint $table) {
                $table->id();
                $table->string('event_key', 30)->unique();
                $table->boolean('is_enabled')->default(true);
                $table->foreignId('alert_sound_id')->nullable()->constrained('alert_sounds')->nullOnDelete();
                $table->unsignedTinyInteger('volume')->default(self::FULL_VOLUME);
                $table->timestamps();
            });
        }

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
        Schema::dropIfExists('alert_sound_events');
        Schema::dropIfExists('alert_sounds');
    }
};
