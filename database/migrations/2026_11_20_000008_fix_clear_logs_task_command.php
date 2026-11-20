<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The "Clear Logs" task was saved as `log:clear`, which does not exist and is
 * not in ScheduledTask::ALLOWED_COMMANDS, so it could never run. The command is
 * `logs:clear`. Whether the task is enabled is left as it was.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('scheduled_tasks')->where('command', 'log:clear')->update(['command' => 'logs:clear']);
    }

    public function down(): void
    {
        // log:clear never worked; nothing to restore.
    }
};
