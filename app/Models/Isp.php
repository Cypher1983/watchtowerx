<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;

class Isp extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'code',
        'country_id',
        'country_name',
        'website',
        'contact_email',
        'contact_phone',
        'info_email',
        'info_phone',
        'sales_email',
        'sales_phone',
        'support_email',
        'support_phone',
        'notes',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'deleted_at' => 'datetime',
    ];

    /**
     * Scope for active ISPs
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope for ISPs by country
     */
    public function scopeByCountry($query, string $country)
    {
        return $query->where(function ($q) use ($country) {
            $q->where('country_name', $country)
                ->orWhereHas('country', function ($countryQuery) use ($country) {
                    $countryQuery->where('name', $country)
                        ->orWhere('code', $country);
                });
        });
    }

    /**
     * Get the country that this ISP belongs to
     */
    public function country()
    {
        return $this->belongsTo(Country::class);
    }

    /**
     * Get the country name (from relationship or legacy field)
     */
    public function getCountryNameAttribute(): ?string
    {
        return $this->country?->name ?? $this->attributes['country_name'] ?? null;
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
        return $this->name . ' (' . $this->code . ')';
    }

    /**
     * Check if ISP has contact information
     */
    public function hasContactInfo(): bool
    {
        return !empty($this->contact_email) || !empty($this->contact_phone);
    }
}
