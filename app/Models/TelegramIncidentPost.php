<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The Telegram post a site's outage alert went out as. Open until the site
 * recovers (or a later outage starts a new post); reminders reply to it and
 * the recovery edits it.
 */
class TelegramIncidentPost extends Model
{
    protected $fillable = [
        'monitored_system_id',
        'channel',
        'telegram_message_id',
        'telegram_activity_id',
        'down_at',
        'closed_at',
    ];

    protected $casts = [
        'monitored_system_id' => 'integer',
        'telegram_message_id' => 'integer',
        'telegram_activity_id' => 'integer',
        'down_at' => 'datetime',
        'closed_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<MonitoredSystem, $this>
     */
    public function system(): BelongsTo
    {
        return $this->belongsTo(MonitoredSystem::class, 'monitored_system_id')->withTrashed();
    }

    /**
     * The log row of the alert, whose text the recovery edits.
     *
     * @return BelongsTo<TelegramActivity, $this>
     */
    public function activity(): BelongsTo
    {
        return $this->belongsTo(TelegramActivity::class, 'telegram_activity_id');
    }

    /**
     * @param  Builder<TelegramIncidentPost>  $query
     * @return Builder<TelegramIncidentPost>
     */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('closed_at');
    }
}
