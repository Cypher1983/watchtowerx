<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Error extends Model
{
    use HasFactory;

    // Specify the table name (optional if it follows Laravel convention)
    protected $table = 'errors';

    // Specify which fields are mass assignable
    protected $fillable = [
        'system_id',
        'error_code',
        'error_type',
        'error_message',
        'occurred_at',
        'created_at',
        'updated_at'
    ];


    protected $dates = ['occurred_at'];

    protected $casts = [
        'occurred_at' => 'datetime',
    ];

    /**
     * Get the occurred_at timestamp in application timezone
     */
    public function getOccurredAtFormattedAttribute(): string
    {
        return $this->occurred_at ? 
            \App\Services\TimezoneService::formatForDisplay($this->occurred_at) : '';
    }
}
