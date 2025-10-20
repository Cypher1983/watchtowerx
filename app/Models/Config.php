<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Config extends Model
{
    use HasFactory;

    protected $fillable = [
        'send_monitored_site_email',
        'send_monitored_site_notifications',
    ];

    protected $casts = [
        'send_monitored_site_email' => 'boolean',
        'send_monitored_site_notifications' => 'boolean',
    ];

    /**
     * Get the single config instance (singleton pattern)
     */
    public static function getInstance()
    {
        $config = self::first();
        
        if (!$config) {
            $config = self::create([
                'send_monitored_site_email' => true,
                'send_monitored_site_notifications' => true,
            ]);
        }
        
        return $config;
    }
}