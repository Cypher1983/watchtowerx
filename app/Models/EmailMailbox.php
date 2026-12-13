<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Crypt;

class EmailMailbox extends Model
{
    use Audited;
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'host',
        'port',
        'encryption',
        'username',
        'password',
        'folder',
        'mark_as_seen',
        'is_active',
        'last_checked_at',
    ];

    /**
     * The monitor's own state: left out of the audit log.
     *
     * @return list<string>
     */
    public function auditIgnored(): array
    {
        return ['last_checked_at'];
    }

    protected $casts = [
        'port' => 'integer',
        'mark_as_seen' => 'boolean',
        'is_active' => 'boolean',
        'last_checked_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    public function setUsernameAttribute(string $value): void
    {
        $this->attributes['username'] = Crypt::encryptString($value);
    }

    public function getUsernameAttribute(string $value): string
    {
        return Crypt::decryptString($value);
    }

    public function setPasswordAttribute(string $value): void
    {
        $this->attributes['password'] = Crypt::encryptString($value);
    }

    public function getPasswordAttribute(string $value): string
    {
        return Crypt::decryptString($value);
    }

    public function scopeActive($query): mixed
    {
        return $query->where('is_active', true);
    }

    /** @return HasMany<EmailRoutingRule, $this> */
    public function routingRules(): HasMany
    {
        return $this->hasMany(EmailRoutingRule::class)->orderBy('priority');
    }

    /** @return HasMany<EmailMailboxProcessedMessage, $this> */
    public function processedMessages(): HasMany
    {
        return $this->hasMany(EmailMailboxProcessedMessage::class);
    }
}
