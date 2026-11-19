<?php

declare(strict_types=1);

namespace App\Services\MonitoredSystemServices;

use App\Exceptions\HealthLogSlimMismatchException;
use App\Models\HealthLog;
use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemAgentSnapshot;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Moves existing health logs to the slim format (metrics on the row, agent
 * facts in a shared snapshot) without losing anything: every row is rebuilt
 * from what was actually written and compared with its original payload
 * before its chunk commits.
 */
class HealthLogSlimmingService
{
    /** @var array<int, MonitoredSystem> */
    private array $systems = [];

    /** @var array<int, MonitoredSystemAgentSnapshot> Facts never change once stored. */
    private array $snapshots = [];

    public function __construct(
        private readonly AgentSnapshotService $agentSnapshots,
        private readonly HealthLogPayloadSplitter $splitter,
    ) {}

    /**
     * Slims the next unslimmed rows after $afterId in one transaction. A dry run
     * does all the work, including verification, then rolls it back.
     *
     * @return array{rows: int, last_id: int, bytes_before: int, bytes_after: int}
     *
     * @throws HealthLogSlimMismatchException
     */
    public function slimChunk(int $afterId, int $limit, ?int $systemId = null, bool $dryRun = false): array
    {
        $logs = HealthLog::query()
            ->whereNull('agent_snapshot_id')
            ->where('id', '>', $afterId)
            ->when($systemId, fn ($query) => $query->where('monitored_system_id', $systemId))
            ->orderBy('id')
            ->limit($limit)
            ->get();

        $result = ['rows' => 0, 'last_id' => $afterId, 'bytes_before' => 0, 'bytes_after' => 0];

        DB::beginTransaction();

        try {
            foreach ($logs as $log) {
                $result['bytes_before'] += strlen((string) $log->getRawOriginal('meta_data'));
                $result['bytes_after'] += $this->slim($log);
                $result['rows']++;
                $result['last_id'] = $log->id;
            }
        } catch (Throwable $e) {
            DB::rollBack();

            throw $e;
        }

        $dryRun ? DB::rollBack() : DB::commit();

        return $result;
    }

    /**
     * @return int Bytes of meta_data now stored for the row.
     */
    private function slim(HealthLog $log): int
    {
        $original = $log->meta_data ?? [];
        $system = $this->systems[$log->monitored_system_id]
            ??= MonitoredSystem::withTrashed()->findOrFail($log->monitored_system_id);

        [$metrics, $snapshot] = $this->agentSnapshots->store($system, $original, $log->created_at ?? now());

        // History rows: their updated_at must not change.
        $log->timestamps = false;
        $log->forceFill(['meta_data' => $metrics, 'agent_snapshot_id' => $snapshot->id])->save();

        $written = (string) $log->getRawOriginal('meta_data');
        $stored = $this->snapshots[$snapshot->id] ??= MonitoredSystemAgentSnapshot::findOrFail($snapshot->id);
        $rebuilt = $this->agentSnapshots->restore(json_decode($written, true) ?? [], $stored);

        if ($this->splitter->normalize($rebuilt) !== $this->splitter->normalize($original)) {
            throw HealthLogSlimMismatchException::forLog($log->id);
        }

        return strlen($written);
    }
}
