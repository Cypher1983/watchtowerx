<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ScheduledTask extends Model
{
    use HasFactory, SoftDeletes;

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
