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
 * Phase 3 — Thin 1-minute-interval beacon logs to 5-minute granularity for
 *            data older than 7 days. Targets beacon-only sites.
 * Phase 4 — Recalculate uptime_30d for every affected monitored system.
 */
class CleanStatusLogs extends Command
{
    protected $signature = 'logs:clean-status
                            {--dry-run : Preview counts without modifying the DB}
                            {--retention=60 : Days of logs to keep (default 60)}
                            {--thin-older-than=7 : Thin beacon logs older than this many days to 5-min granularity}
                            {--uptime-only : Skip all log cleanup — only recalculate uptime_30d for all active systems}';

    protected $description = 'Prune, deduplicate, and thin monitored_system_status_logs';

    private const THIN_INTERVAL = 5; // target granularity in minutes for beacon thinning

    public function handle(): int
    {
        $dryRun        = (bool) $this->option('dry-run');
        $retentionDays = (int) $this->option('retention');
        $thinOlderThan = (int) $this->option('thin-older-than');

        if ($this->option('uptime-only')) {
            $this->newLine();
            $ids = MonitoredSystem::where('is_active', true)->pluck('id')->toArray();
            $this->recalculateUptime($ids);
            $this->newLine();
            $this->info('Done.');
            return 0;
        }

        if ($dryRun) {
            $this->warn('DRY RUN — no data will be modified.');
        }

        $this->newLine();
        $affected = [];

        $affected = array_merge($affected, $this->pruneOldRows($retentionDays, $dryRun));
        $affected = array_merge($affected, $this->removeMinuteDuplicates($dryRun));
        $affected = array_merge($affected, $this->thinBeaconLogs($thinOlderThan, $dryRun));

        if (!$dryRun && !empty($affected)) {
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
        $count  = MonitoredSystemStatusLog::where('checked_at', '<', $cutoff)->count();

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
            $ids   = MonitoredSystemStatusLog::where('checked_at', '<', $cutoff)->limit(5000)->pluck('id');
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
        $affected   = [];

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

    /**
     * Phase 3: for beacon-only sites, keep one log per 5-minute bucket for
     * data older than $olderThanDays, reducing table bloat from 1-min beacons.
     */
    private function thinBeaconLogs(int $olderThanDays, bool $dryRun): array
    {
        $cutoff = now()->subDays($olderThanDays);

        $beaconSites = MonitoredSystem::where('enable_beaconx_monitoring', true)
            ->where('enable_cron_monitoring', false)
            ->get(['id', 'name']);

        if ($beaconSites->isEmpty()) {
            $this->line('Phase 3 — No beacon-only sites found, skipping');
            return [];
        }

        $affected = [];

        foreach ($beaconSites as $site) {
            // Find 5-minute buckets with >1 row older than the cutoff.
            $buckets = MonitoredSystemStatusLog::where('monitored_system_id', $site->id)
                ->where('checked_at', '<', $cutoff)
                ->selectRaw(
                    "DATE_FORMAT(
                        checked_at - INTERVAL (MINUTE(checked_at) % " . self::THIN_INTERVAL . ") MINUTE,
                        '%Y-%m-%d %H:%i'
                    ) as bucket,
                    COUNT(*) as cnt,
                    MIN(id) as keep_id"
                )
                ->groupBy('bucket')
                ->havingRaw('COUNT(*) > 1')
                ->get();

            $toDelete = $buckets->sum(fn ($b) => $b->cnt - 1);
            $this->line("  Phase 3 — {$site->name}: {$toDelete} rows thinned to " . self::THIN_INTERVAL . "-min granularity");

            if ($toDelete === 0 || $dryRun) {
                continue;
            }

            foreach ($buckets->chunk(500) as $chunk) {
                foreach ($chunk as $bucket) {
                    MonitoredSystemStatusLog::where('monitored_system_id', $site->id)
                        ->where('checked_at', '<', $cutoff)
                        ->whereRaw(
                            "DATE_FORMAT(
                                checked_at - INTERVAL (MINUTE(checked_at) % " . self::THIN_INTERVAL . ") MINUTE,
                                '%Y-%m-%d %H:%i'
                            ) = ?",
                            [$bucket->bucket]
                        )
                        ->where('id', '>', $bucket->keep_id)
                        ->delete();
                }

                $this->output->write('.');
            }

            $this->line('');
            $affected[] = $site->id;
        }

        return $affected;
    }

    /** Phase 4: recalculate uptime_30d for every system whose logs changed. */
    private function recalculateUptime(array $systemIds): void
    {
        $this->line('Phase 4 — Recalculating uptime for ' . count($systemIds) . ' system(s)');

        MonitoredSystem::whereIn('id', $systemIds)->each(function (MonitoredSystem $site) {
            $site->updateUptimeCache();
            $this->output->write('.');
        });

        $this->line(' done');
    }
}
