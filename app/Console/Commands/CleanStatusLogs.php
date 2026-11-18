<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemStatusLog;
use Illuminate\Console\Command;

/**
 * One-shot cleanup for monitored_system_status_logs.
 *
 * Phase 1 — Prune rows older than the retention window (default 60 days).
 *            Uptime calculation only reads the last 30 days so 60 days is safe.
 * Phase 2 — Remove within-minute duplicates caused by concurrent cron runs.
 *            Processed per-site so no enormous NOT IN clause is needed.
 * Phase 3 — Recalculate uptime_30d for every affected monitored system.
 */
class CleanStatusLogs extends Command
{
    protected $signature = 'logs:clean-status
                            {--dry-run : Preview counts without modifying the DB}
                            {--retention=60 : Days of logs to keep (default 60)}
                            {--uptime-only : Skip all log cleanup — only recalculate uptime_30d for all active systems}
                            {--force : Required to actually delete rows (never allowed in production)}';

    protected $description = 'Prune and deduplicate monitored_system_status_logs';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $retentionDays = (int) $this->option('retention');

        if ($this->option('uptime-only')) {
            $this->newLine();
            $ids = MonitoredSystem::where('is_active', true)->pluck('id')->toArray();
            $this->recalculateUptime($ids);
            $this->newLine();
            $this->info('Done.');

            return 0;
        }

        // Status logs are monitoring history; deleting them must be a deliberate, non-production act.
        if (! $dryRun && app()->isProduction()) {
            $this->error('Refusing to delete status-log history in production. Use --dry-run or --uptime-only.');

            return self::FAILURE;
        }

        if (! $dryRun && ! $this->option('force')) {
            $this->error('This permanently deletes status-log history. Re-run with --force, or use --dry-run to preview.');

            return self::FAILURE;
        }

        if ($dryRun) {
            $this->warn('DRY RUN — no data will be modified.');
        }

        $this->newLine();
        $affected = [];

        $affected = array_merge($affected, $this->pruneOldRows($retentionDays, $dryRun));
        $affected = array_merge($affected, $this->removeMinuteDuplicates($dryRun));

        if (! $dryRun && ! empty($affected)) {
            $this->recalculateUptime(array_unique($affected));
        }

        $this->newLine();
        $this->info('Done.');

        return 0;
    }

    /** Phase 1: batch-delete rows older than $days. */
    private function pruneOldRows(int $days, bool $dryRun): array
    {
        $cutoff = now()->subDays($days);
        $count = MonitoredSystemStatusLog::where('checked_at', '<', $cutoff)->count();

        $this->line("Phase 1 — Prune rows older than {$days} days: {$count} rows");

        if ($count === 0 || $dryRun) {
            return [];
        }

        $affected = MonitoredSystemStatusLog::where('checked_at', '<', $cutoff)
            ->distinct()
            ->pluck('monitored_system_id')
            ->toArray();

        $deleted = 0;

        do {
            $ids = MonitoredSystemStatusLog::where('checked_at', '<', $cutoff)->limit(5000)->pluck('id');
            $batch = $ids->count();

            if ($batch === 0) {
                break;
            }

            $deleted += MonitoredSystemStatusLog::whereIn('id', $ids)->delete();
            $this->output->write('.');
        } while ($batch === 5000);

        $this->line(" deleted {$deleted}");

        return $affected;
    }

    /**
     * Phase 2: for each site, find minute buckets with >1 row and delete all but
     * the lowest-ID entry. Processed per-site to keep queries small.
     */
    private function removeMinuteDuplicates(bool $dryRun): array
    {
        $siteIds = MonitoredSystemStatusLog::distinct()->pluck('monitored_system_id');

        $totalDupes = 0;
        $affected = [];

        foreach ($siteIds as $siteId) {
            $buckets = MonitoredSystemStatusLog::where('monitored_system_id', $siteId)
                ->selectRaw("DATE_FORMAT(checked_at, '%Y-%m-%d %H:%i') as bucket, COUNT(*) as cnt, MIN(id) as keep_id")
                ->groupBy('bucket')
                ->havingRaw('COUNT(*) > 1')
                ->get();

            if ($buckets->isEmpty()) {
                continue;
            }

            $siteDupes = $buckets->sum(fn ($b) => $b->cnt - 1);
            $totalDupes += $siteDupes;
            $name = MonitoredSystem::find($siteId)?->name ?? "ID {$siteId}";
            $this->line("  Phase 2 — {$name}: {$siteDupes} duplicates");

            if ($dryRun) {
                continue;
            }

            foreach ($buckets as $bucket) {
                MonitoredSystemStatusLog::where('monitored_system_id', $siteId)
                    ->whereRaw("DATE_FORMAT(checked_at, '%Y-%m-%d %H:%i') = ?", [$bucket->bucket])
                    ->where('id', '>', $bucket->keep_id)
                    ->delete();
            }

            $affected[] = $siteId;
        }

        $this->line("Phase 2 — Total duplicates removed: {$totalDupes}");

        return $affected;
    }

    /** Phase 3: recalculate uptime_30d for every system whose logs changed. */
    private function recalculateUptime(array $systemIds): void
    {
        $this->line('Phase 3 — Recalculating uptime for '.count($systemIds).' system(s)');

        MonitoredSystem::whereIn('id', $systemIds)->each(function (MonitoredSystem $site) {
            $site->updateUptimeCache();
            $this->output->write('.');
        });

        $this->line(' done');
    }
}
