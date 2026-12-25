<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Environment;
use App\Enums\TelegramAlertType;
use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Where one type of alert goes on Telegram, for every environment
 * (Environment::ALL) or one: a channel, nowhere (is_off), or the default when
 * neither is set. Rows are only ever updated, never deleted.
 */
class TelegramAlertRoute extends Model
{
    use Audited;

    protected $fillable = [
        'alert_type',
        'environment',
        'telegram_config_id',
        'is_off',
    ];

    protected $attributes = [
        'environment' => Environment::ALL,
        'is_off' => false,
    ];

    protected $casts = [
        'alert_type' => TelegramAlertType::class,
        'telegram_config_id' => 'integer',
        'is_off' => 'boolean',
    ];

    /**
     * @return BelongsTo<TelegramConfig, $this>
     */
    public function telegramConfig(): BelongsTo
    {
        return $this->belongsTo(TelegramConfig::class);
    }

    /** What the audit log calls the route: "Daily digest", or "Outages (Staging)". */
    public function getNameAttribute(): string
    {
        $label = $this->alert_type->label();

        return $this->environment === Environment::ALL ? $label : "{$label} ({$this->environment})";
    }

    /** A row is created empty and then updated, so only the update says what was chosen. */
    public function auditEvents(): array
    {
        return ['updated'];
    }
}
