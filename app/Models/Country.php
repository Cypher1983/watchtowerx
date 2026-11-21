<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Country extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'name',
        'code',
        'code_alpha3',
        'phone_code',
        'currency_code',
        'currency_symbol',
        'flag',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    /**
     * Scope for active countries
     */
    public function scopeActive($query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope for countries by code
     */
    public function scopeByCode($query, $code): Builder
    {
        return $query->where('code', $code);
    }

    /**
     * Get the ISPs for this country
     *
     * @return HasMany<Isp, $this>
     */
    public function isps(): HasMany
    {
        return $this->hasMany(Isp::class);
    }
}
