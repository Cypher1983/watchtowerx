<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

class TelegramConfig extends Model
{
    use Audited;

    protected $fillable = [
        'name',
        'bot_token',
        'chat_id',
        'description',
        'is_active',
        'webhook_connected_at',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'webhook_connected_at' => 'datetime',
    ];

    /**
     * The decrypted bot token grants full control of the bot. Keep it out of
     * every array/JSON form (Inertia props, cached arrays, API responses).
     */
    protected $hidden = ['bot_token'];

    /**
     * Encrypt token when setting
     */
    public function setBotTokenAttribute($value): void
    {
        $this->attributes['bot_token'] = Crypt::encryptString($value);
    }

    /**
     * Decrypt token when getting
     */
    public function getBotTokenAttribute($value): string
    {
        return Crypt::decryptString($value);
    }

    /**
     * Scope for active configs
     */
    public function scopeActive($query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Get config by name
     */
    public static function getByName(string $name): ?self
    {
        return self::where('name', $name)->active()->first();
    }

    /**
     * Get the route key for the model.
     */
    public function getRouteKeyName(): string
    {
        return 'name';
    }
}
