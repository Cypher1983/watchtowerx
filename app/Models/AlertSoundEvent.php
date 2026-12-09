<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * How one kind of event sounds on the Ops Board TV: whether it does, which
 * sound (none = its built-in tone) and how loud. One fixed row per key,
 * created by its migration and only ever updated, so no soft deletes.
 */
class AlertSoundEvent extends Model
{
    /** Every kind of event that sounds, most severe first (as the TV ranks them). */
    public const KEYS = [
        'outage', 'beacon_silent', 'failed_build', 'cron_failed', 'ticket_urgent', 'ticket_opened',
        'recovered', 'beacon_back', 'cron_recovered', 'deploy', 'release', 'merge', 'push',
    ];

    public const MAX_VOLUME = 100;

    protected $fillable = [
        'event_key',
        'is_enabled',
        'alert_sound_id',
        'volume',
    ];

    protected $casts = [
        'is_enabled' => 'boolean',
        'alert_sound_id' => 'integer',
        'volume' => 'integer',
    ];

    /**
     * The chosen sound; null while it is deleted, so the event falls back to its tone.
     *
     * @return BelongsTo<AlertSound, $this>
     */
    public function sound(): BelongsTo
    {
        return $this->belongsTo(AlertSound::class, 'alert_sound_id');
    }
}
