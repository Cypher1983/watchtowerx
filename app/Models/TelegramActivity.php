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

    /** An earlier message's text changed, e.g. an outage post marked recovered. */
    public const KIND_EDIT = 'edit';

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

    /**
     * A message that did not get through, to a channel still named, and not
     * already delivered by an earlier resend. Photos are not kept, so they
     * cannot be sent again. Uses the `resent` flag when the query loaded it
     * (scopeWithResent), so a list asks once rather than per row.
     */
    public function canBeResent(): bool
    {
        if ($this->kind !== self::KIND_MESSAGE || $this->status === self::STATUS_SENT || $this->channel === null) {
            return false;
        }

        $resent = array_key_exists('resent', $this->getAttributes())
            ? (bool) $this->getAttribute('resent')
            : $this->resends()->withStatus(self::STATUS_SENT)->exists();

        return ! $resent;
    }

    /**
     * Adds `resent`: whether a later resend of the row got through.
     *
     * @param  Builder<TelegramActivity>  $query
     * @return Builder<TelegramActivity>
     */
    public function scopeWithResent(Builder $query): Builder
    {
        return $query->withExists(['resends as resent' => fn (Builder $resends) => $resends->where('status', self::STATUS_SENT)]);
    }
}
