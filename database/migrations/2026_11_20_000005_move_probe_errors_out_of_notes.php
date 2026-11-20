<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * HTTP probes used to write their error into notes. Move notes that are
 * exactly one of the probe's own messages into last_error, so the field holds
 * user text again. Anything else is left alone; nothing is discarded.
 * Rows that already have a last_error are skipped, so re-running is a no-op.
 */
return new class extends Migration
{
    /** Every message UrlMonitorService has written to notes. */
    private const PROBE_ERROR_PATTERNS = [
        '/^Server Error \(HTTP \d+\)$/',
        '/^Client Error \(HTTP \d+\)$/',
        '/^HTTP \d+$/',
        '/^(Could not resolve host|Connection timeout|Connection refused|Transient check failure)$/',
        '/^Connection error: /',
        '/^Blocked: URL does not resolve to a public address$/',
    ];

    public function up(): void
    {
        DB::table('monitored_systems')
            ->whereNotNull('notes')
            ->whereNull('last_error')
            ->orderBy('id')
            ->get(['id', 'notes'])
            ->filter(fn (object $system) => $this->isProbeError($system->notes))
            ->each(fn (object $system) => DB::table('monitored_systems')
                ->where('id', $system->id)
                ->update(['last_error' => $system->notes, 'notes' => null]));
    }

    public function down(): void
    {
        // The notes column only ever held these by mistake; last_error keeps them.
    }

    private function isProbeError(string $notes): bool
    {
        foreach (self::PROBE_ERROR_PATTERNS as $pattern) {
            if (preg_match($pattern, $notes) === 1) {
                return true;
            }
        }

        return false;
    }
};
