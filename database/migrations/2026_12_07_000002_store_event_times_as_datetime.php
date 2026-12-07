<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Production runs MariaDB with explicit_defaults_for_timestamp off, which gave
 * the first TIMESTAMP NOT NULL column of each of these tables ON UPDATE
 * CURRENT_TIMESTAMP: any update of a row overwrote when its event happened.
 * DATETIME is never rewritten by the server. Values are kept as stored.
 *
 * The same setting gave the second TIMESTAMP NOT NULL column of a table a
 * zero-date default, which strict mode refuses in any ALTER of that table, so
 * those columns are converted first.
 */
return new class extends Migration
{
    /** @var list<array{string, string}> [table, column], in the order they are converted */
    private const COLUMNS = [
        ['monitored_system_agent_snapshots', 'last_seen_at'],
        ['github_pull_requests', 'github_updated_at'],
        ['monitored_system_active_logs', 'changed_at'],
        ['errors', 'occurred_at'],
        ['resolv_outage_tickets', 'down_at'],
        ['monitored_system_agent_snapshots', 'first_seen_at'],
        ['email_mailbox_processed_messages', 'processed_at'],
        ['github_deploys', 'deployed_at'],
        ['github_pull_requests', 'opened_at'],
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as [$table, $column]) {
            Schema::table($table, function (Blueprint $blueprint) use ($column) {
                $blueprint->dateTime($column)->change();
            });
        }
    }

    /**
     * Back to TIMESTAMP NOT NULL. On a server with explicit_defaults_for_timestamp
     * off this brings the self-updating column back.
     */
    public function down(): void
    {
        foreach (array_reverse(self::COLUMNS) as [$table, $column]) {
            Schema::table($table, function (Blueprint $blueprint) use ($column) {
                $blueprint->timestamp($column)->change();
            });
        }
    }
};
