<?php

declare(strict_types=1);

use App\Models\HealthLog;
use App\Models\MonitoredSystem;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Status logs written before the source column existed (and by the old beacon
 * path afterwards) have source NULL. Label only the rows whose origin can be
 * proven from the data, and leave genuinely ambiguous rows NULL:
 *
 *  - a system that never sent a beacon can only have HTTP rows;
 *  - rows older than a system's first beacon can only be HTTP;
 *  - once the HTTP path started writing source = 'http', any NULL row written
 *    after that moment came from the beacon path.
 *
 * Walks the primary key in fixed ranges so each batch reads pages sequentially
 * (a per-system walk via the secondary index costs a random read per row), and
 * does not touch updated_at.
 */
return new class extends Migration
{
    private const TABLE = 'monitored_system_status_logs';

    private const ID_RANGE = 50000;

    public function up(): void
    {
        $httpSourceSince = DB::table(self::TABLE)->where('source', 'http')->min('checked_at');

        $firstBeaconAt = [];
        $neverBeaconed = [];
        foreach (MonitoredSystem::withTrashed()->pluck('id') as $systemId) {
            $first = HealthLog::where('monitored_system_id', $systemId)->min('created_at');

            if ($first === null) {
                $neverBeaconed[] = $systemId;
            } else {
                $firstBeaconAt[$systemId] = $first;
            }
        }

        $minId = DB::table(self::TABLE)->whereNull('source')->min('id');
        $maxId = DB::table(self::TABLE)->whereNull('source')->max('id');

        if ($minId === null) {
            return;
        }

        for ($from = (int) $minId; $from <= (int) $maxId; $from += self::ID_RANGE) {
            $range = [$from, $from + self::ID_RANGE - 1];

            if ($neverBeaconed !== []) {
                $this->nullRowsIn($range)
                    ->whereIn('monitored_system_id', $neverBeaconed)
                    ->update(['source' => 'http']);
            }

            if ($firstBeaconAt !== []) {
                $this->nullRowsIn($range)
                    ->where(function (Builder $query) use ($firstBeaconAt) {
                        foreach ($firstBeaconAt as $systemId => $first) {
                            $query->orWhere(fn (Builder $q) => $q
                                ->where('monitored_system_id', $systemId)
                                ->where('checked_at', '<', $first));
                        }
                    })
                    ->update(['source' => 'http']);

                if ($httpSourceSince !== null) {
                    $this->nullRowsIn($range)
                        ->whereIn('monitored_system_id', array_keys($firstBeaconAt))
                        ->where('checked_at', '>=', $httpSourceSince)
                        ->update(['source' => 'beacon']);
                }
            }
        }
    }

    public function down(): void
    {
        // Irreversible: labelled rows cannot be told apart from rows written with a source.
    }

    /**
     * @param  array{0: int, 1: int}  $range
     */
    private function nullRowsIn(array $range): Builder
    {
        return DB::table(self::TABLE)->whereBetween('id', $range)->whereNull('source');
    }
};
