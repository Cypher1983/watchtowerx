<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Isp extends Model
{
    use Audited;
    use HasFactory, SoftDeletes;

    /** Outage emails only when someone sends one. */
    public const EMAIL_POLICY_MANUAL = 'manual';

    /** The site's Telegram down alert offers a button that sends the email. */
    public const EMAIL_POLICY_ASK = 'ask';

    /** WatchTowerX emails once the outage has lasted the ISP's wait, when it looks like the ISP's. */
    public const EMAIL_POLICY_AUTO = 'auto';

    public const EMAIL_POLICIES = [self::EMAIL_POLICY_MANUAL, self::EMAIL_POLICY_ASK, self::EMAIL_POLICY_AUTO];

    /** The wait before an automatic email when the ISP sets none. */
    public const DEFAULT_EMAIL_AFTER_MINUTES = 15;

    /** The longest wait an ISP may set: one day. */
    public const MAX_EMAIL_AFTER_MINUTES = 1440;

    protected $fillable = [
        'name',
        'code',
        'country_id',
        'website',
        'info_email',
        'info_phone',
        'sales_email',
        'sales_phone',
        'support_email',
        'support_phone',
        'cc_emails',
        'outage_email_policy',
        'outage_email_after_minutes',
        'notes',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'cc_emails' => 'array',
        'outage_email_policy' => 'string',
        'outage_email_after_minutes' => 'integer',
        'deleted_at' => 'datetime',
    ];

    /**
     * Scope for active ISPs
     */
    public function scopeActive($query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope for ISPs by country
     */
    public function scopeByCountry($query, string $country): Builder
    {
        return $query->whereHas('country', function ($countryQuery) use ($country) {
            $countryQuery->where('name', $country)
                ->orWhere('code', $country);
        });
    }

    /**
     * Get the country that this ISP belongs to
     *
     * @return BelongsTo<Country, $this>
     */
    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    /**
     * Sites carried by this ISP.
     *
     * @return HasMany<MonitoredSystem, $this>
     */
    public function monitoredSystems(): HasMany
    {
        return $this->hasMany(MonitoredSystem::class);
    }

    /**
     * Our alert contacts copied on this ISP's outage emails.
     *
     * @return BelongsToMany<AlertContact, $this>
     */
    public function outageCcContacts(): BelongsToMany
    {
        return $this->belongsToMany(AlertContact::class, 'alert_contact_isp_outage_cc');
    }

    /**
     * Outage emails to this ISP, history kept forever.
     *
     * @return HasMany<IspNotification, $this>
     */
    public function notifications(): HasMany
    {
        return $this->hasMany(IspNotification::class);
    }

    /**
     * Get the country name (from relationship)
     */
    public function getCountryNameAttribute(): ?string
    {
        return $this->country?->name;
    }

    /**
     * Get the country code (from relationship)
     */
    public function getCountryCodeAttribute(): ?string
    {
        return $this->country?->code;
    }

    /**
     * Get the display name with code
     */
    public function getDisplayNameAttribute(): string
    {
        return $this->name.' ('.$this->code.')';
    }

    /**
     * Check if ISP has contact information
     */
    public function hasContactInfo(): bool
    {
        return false; // No general contact info, only department-specific
    }
}
