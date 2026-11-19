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

    /**
     * Exact command strings that may be scheduled or executed from the UI.
     * The command column reaches Artisan::call() and the shell-backed scheduler,
     * so anything else (tinker, migrate, db:*, admin:*, data-deleting commands)
     * must never be accepted.
     */
    public const ALLOWED_COMMANDS = [
        'monitor:urls',
        'app:check-heartbeats',
        'email:monitor-mailboxes',
        'email:monitor-ra-support-email',
        'email:monitor-sanral-email',
        'logs:clear',
        'logs:clear --keep-files',
        'stats:rollup',
    ];

    protected $casts = [
        'is_enabled' => 'boolean',
        'options' => 'array',
    ];

    public static function isAllowedCommand(?string $command): bool
    {
        return in_array($command, self::ALLOWED_COMMANDS, true);
    }
}
