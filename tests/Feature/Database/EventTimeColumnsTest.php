<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

/*
 * Production runs MariaDB with explicit_defaults_for_timestamp off, which
 * gives a table's first TIMESTAMP NOT NULL column ON UPDATE CURRENT_TIMESTAMP:
 * every update of the row would overwrite when the event happened. The tests
 * run on MySQL with it on, so they cannot see that; these columns are
 * DATETIME, which no server rewrites.
 */
it('stores when an event happened as DATETIME, which no server rewrites on update', function (string $table, string $column) {
    expect(Schema::getColumnType($table, $column))->toBe('datetime');
})->with([
    ['monitored_system_active_logs', 'changed_at'],
    ['errors', 'occurred_at'],
    ['resolv_outage_tickets', 'down_at'],
    ['monitored_system_agent_snapshots', 'first_seen_at'],
    ['email_mailbox_processed_messages', 'processed_at'],
    ['github_deploys', 'deployed_at'],
    ['github_pull_requests', 'opened_at'],
    // Given a zero-date default on the same server, which blocks any ALTER of their table.
    ['monitored_system_agent_snapshots', 'last_seen_at'],
    ['github_pull_requests', 'github_updated_at'],
]);

it('lets no column but updated_at change itself when its row is updated', function () {
    $selfUpdating = DB::table('information_schema.columns')
        ->where('table_schema', DB::getDatabaseName())
        ->where('extra', 'like', '%on update%')
        ->where('column_name', '!=', 'updated_at')
        ->orderBy('table_name')
        ->get(['table_name', 'column_name'])
        ->map(fn (object $column) => implode('.', array_values((array) $column)))
        ->all();

    expect($selfUpdating)->toBe([]);
});
