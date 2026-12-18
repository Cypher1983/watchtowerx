<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ScheduledTask extends Model
{
    use Audited;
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
        'logs:clear',
        'logs:clear --keep-files',
        'stats:rollup',
        'github:sync',
        'releases:sync',
        'advisories:sync',
        'expiry:check',
        'alerts:escalate',
        'maintenance:apply',
        'digest:send',
        'security:evaluate',
        'security:scan',
        'isp-emails:send-due',
        'health:rollup-hours',
        'cron:check-limits',
    ];

    protected $casts = [
        'is_enabled' => 'boolean',
        'options' => 'array',
    ];

    /**
     * A plain *.log file name; task output may only be appended to such a file
     * inside storage/logs.
     */
    public const OUTPUT_LOG_NAME_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9._-]*\.log$/';

    public static function isAllowedCommand(?string $command): bool
    {
        return in_array($command, self::ALLOWED_COMMANDS, true);
    }

    /**
     * Where to append the task's output, or null for nowhere. Only the file name
     * of options.appendOutputTo is used and it always lands in storage/logs, so a
     * task can never write to arbitrary files (e.g. under public/). Existing rows
     * holding an absolute path to storage/logs/x.log keep working.
     */
    public function outputLogPath(): ?string
    {
        $configured = $this->options['appendOutputTo'] ?? null;

        if (! is_string($configured) || $configured === '') {
            return null;
        }

        $name = basename(str_replace('\\', '/', $configured));

        return preg_match(self::OUTPUT_LOG_NAME_PATTERN, $name) === 1 ? storage_path('logs/'.$name) : null;
    }
}
