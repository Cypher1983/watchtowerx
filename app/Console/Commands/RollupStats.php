<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\MonitoredSystem;
use App\Services\MonitoredSystemServices\StatsRollupService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Recomputes daily stats for finished days. Idempotent: by default it redoes
 * the last two days, so late writes (e.g. a silence resolved after midnight)
 * are picked up; --from rebuilds any range of history.
 */
class RollupStats extends Command
{
    /** Days re-rolled by default, ending yesterday. */
    private const DEFAULT_DAYS = 2;

    protected $signature = 'stats:rollup
                            {--from= : First day (Y-m-d); default '.self::DEFAULT_DAYS.' days ago}
                            {--to= : Last day (Y-m-d); default and maximum yesterday}
                            {--system= : Only this monitored system id}';

    protected $description = 'Roll up daily uptime and activity stats from raw monitoring history';

    public function handle(StatsRollupService $rollups): int
    {
        if (($range = $this->dayRange()) === null) {
            return self::FAILURE;
        }

        [$from, $to] = $range;
        $systems = MonitoredSystem::query()
            ->when($this->option('system'), fn ($query, $id) => $query->whereKey((int) $id))
            ->get();

        foreach ($systems as $system) {
            for ($day = $from->copy(); $day->lessThanOrEqualTo($to); $day->addDay()) {
                $rollups->rollupDay($system, $day);
            }
        }

        $this->info("Rolled up {$systems->count()} systems from {$from->toDateString()} to {$to->toDateString()}.");

        return self::SUCCESS;
    }

    /**
     * @return array{Carbon, Carbon}|null
     */
    private function dayRange(): ?array
    {
        $yesterday = now()->subDay()->startOfDay();

        try {
            $from = $this->option('from') ? Carbon::parse($this->option('from'))->startOfDay() : $yesterday->copy()->subDays(self::DEFAULT_DAYS - 1);
            $to = $this->option('to') ? Carbon::parse($this->option('to'))->startOfDay() : $yesterday->copy();
        } catch (Throwable) {
            $this->error('--from and --to must be dates (Y-m-d).');

            return null;
        }

        if ($to->greaterThan($yesterday)) {
            $this->error('Only finished days can be rolled up; --to must be yesterday or earlier.');

            return null;
        }

        if ($from->greaterThan($to)) {
            $this->error('--from must not be after --to.');

            return null;
        }

        return [$from, $to];
    }
}
