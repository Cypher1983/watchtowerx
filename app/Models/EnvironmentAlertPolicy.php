<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Environment;
use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;

/**
 * Which alert channels one environment uses, and the Telegram channel its
 * alerts go to (null: the monitoring alerts channel), and its quiet hours
 * ("HH:MM:SS" wall-clock times, both null for none), and how long an outage
 * may go unacknowledged before the people on call are paged (null: never),
 * and whether its sites' ISPs may be emailed automatically (isp_email).
 * One fixed row per
 * environment, created by its migration and only ever updated.
 */
class EnvironmentAlertPolicy extends Model
{
    use Audited;

    /** The channels a policy switches, as its columns. */
    public const CHANNELS = ['telegram', 'email', 'sound'];

    protected $fillable = [
        'environment',
        'telegram',
        'email',
        'sound',
        'isp_email',
        'telegram_config_id',
        'quiet_from',
        'quiet_until',
        'escalate_after_minutes',
    ];

    protected $casts = [
        'environment' => Environment::class,
        'telegram' => 'boolean',
        'email' => 'boolean',
        'sound' => 'boolean',
        'isp_email' => 'boolean',
        'telegram_config_id' => 'integer',
        'quiet_from' => 'string',
        'quiet_until' => 'string',
        'escalate_after_minutes' => 'integer',
    ];
}
