<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ScheduledTask extends Model
{
    use HasFactory;

    protected $fillable = [
        'task_name',
        'command',
        'cron_expression',
        'is_enabled',
        'options',
    ];

    protected $casts = [
        'is_enabled' => 'boolean',
        'options' => 'array',
    ];
}
