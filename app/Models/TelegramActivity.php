<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One Telegram send: a message or a photo, sent, failed or held while
 * Telegram is paused. Rows are history and are never deleted.
 */
class TelegramActivity extends Model
{
    public const STATUS_SENT = 'sent';

    public const STATUS_FAILED = 'failed';

    /** Not sent because Telegram is paused in Settings. */
    public const STATUS_HELD = 'held';

    public const STATUSES = [self::STATUS_SENT, self::STATUS_FAILED, self::STATUS_HELD];

    public const KIND_MESSAGE = 'message';

    public const KIND_PHOTO = 'photo';

    /** Telegram's errors can be long HTML pages; the log keeps the start. */
    public const MAX_ERROR_LENGTH = 1000;

    protected $table = 'telegram_activity';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'message_text',
        'channel',
        'kind',
        'status',
        'error',
        'telegram_message_id',
        'parse_mode',
        'disable_link_preview',
        'resend_of_id',
        'sent_at',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'sent_at' => 'datetime',
        'telegram_message_id' => 'integer',
        'disable_link_preview' => 'boolean',
        'resend_of_id' => 'integer',
    ];

    public $timestamps = false;

    /**
     * The send this one repeated.
     *
     * @return BelongsTo<TelegramActivity, $this>
     */
    public function resendOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'resend_of_id');
    }

    /**
     * The sends that repeated this one.
     *
     * @return HasMany<TelegramActivity, $this>
     */
    public function resends(): HasMany
    {
        return $this->hasMany(self::class, 'resend_of_id');
    }

    /**
     * @param  Builder<TelegramActivity>  $query
     * @return Builder<TelegramActivity>
     */
    public function scopeWithStatus(Builder $query, string $status): Builder
    {
        return $query->where('status', $status);
    }
}
