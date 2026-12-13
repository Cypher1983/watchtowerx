<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Environment;
use Illuminate\Database\Eloquent\Model;

/**
 * Which alert channels one environment uses, and the Telegram channel its
 * alerts go to (null: the monitoring alerts channel). One fixed row per
 * environment, created by its migration and only ever updated.
 */
class EnvironmentAlertPolicy extends Model
{
    /** The channels a policy switches, as its columns. */
    public const CHANNELS = ['telegram', 'email', 'sound'];

    protected $fillable = [
        'environment',
        'telegram',
        'email',
        'sound',
        'telegram_config_id',
    ];

    protected $casts = [
        'environment' => Environment::class,
        'telegram' => 'boolean',
        'email' => 'boolean',
        'sound' => 'boolean',
        'telegram_config_id' => 'integer',
    ];
}
