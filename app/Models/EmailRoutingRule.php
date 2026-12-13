<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EmailRoutingRule extends Model
{
    use Audited;
    use HasFactory;

    protected $fillable = [
        'email_mailbox_id',
        'name',
        'priority',
        'subject_contains',
        'subject_regex',
        'from_contains',
        'from_regex',
        'match_mode',
        'telegram_config_id',
        'header_text',
        'message_template',
        'stop_processing',
        'is_active',
        'disable_link_preview',
    ];

    protected $casts = [
        'priority' => 'integer',
        'stop_processing' => 'boolean',
        'is_active' => 'boolean',
        'disable_link_preview' => 'boolean',
    ];

    public function scopeActive($query): mixed
    {
        return $query->where('is_active', true);
    }

    /** @return BelongsTo<EmailMailbox, $this> */
    public function mailbox(): BelongsTo
    {
        return $this->belongsTo(EmailMailbox::class, 'email_mailbox_id');
    }

    /** @return BelongsTo<TelegramConfig, $this> */
    public function telegramConfig(): BelongsTo
    {
        return $this->belongsTo(TelegramConfig::class);
    }

    /** @return HasMany<EmailFieldExtraction, $this> */
    public function fieldExtractions(): HasMany
    {
        return $this->hasMany(EmailFieldExtraction::class)->orderBy('priority');
    }
}
