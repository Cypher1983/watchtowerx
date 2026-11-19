<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Exceptions\HealthLogSlimMismatchException;
use App\Services\MonitoredSystemServices\HealthLogSlimmingService;
use Illuminate\Console\Command;

/**
 * One-off backfill: moves existing health logs to the slim format. Lossless
 * (every row is verified before its chunk commits), idempotent (slimmed rows
 * are skipped) and resumable (--from-id).
 */
class SlimHealthLogs extends Command
{
    private const MAX_CHUNK = 5000;

    private const BYTES_PER_MB = 1048576;

    protected $signature = 'health-logs:slim
                            {--dry-run : Do and verify everything, then roll back}
                            {--chunk=1000 : Rows per transaction}
                            {--system= : Only this monitored system id}
                            {--from-id=0 : Resume after this health log id}';

    protected $description = 'Move agent facts out of existing health logs into shared snapshots, losslessly';

    /** @var array{rows: int, bytes_before: int, bytes_after: int} */
    private array $totals;

    public function handle(HealthLogSlimmingService $slimming): int
    {
        $this->totals = ['rows' => 0, 'bytes_before' => 0, 'bytes_after' => 0];

        if (($chunk = $this->chunkSize()) === null) {
            return self::FAILURE;
        }

        $afterId = (int) $this->option('from-id');
        $systemId = $this->option('system') !== null ? (int) $this->option('system') : null;

        do {
            try {
                $result = $slimming->slimChunk($afterId, $chunk, $systemId, (bool) $this->option('dry-run'));
            } catch (HealthLogSlimMismatchException $e) {
                $this->error($e->getMessage().' Its chunk was rolled back. Resume with --from-id='.$afterId.'.');

                return self::FAILURE;
            }

            $afterId = $this->record($result);
        } while ($result['rows'] > 0);

        $this->summarise();

        return self::SUCCESS;
    }

    private function chunkSize(): ?int
    {
        $chunk = (int) $this->option('chunk');

        if ($chunk < 1 || $chunk > self::MAX_CHUNK) {
            $this->error('--chunk must be between 1 and '.self::MAX_CHUNK.'.');

            return null;
        }

        return $chunk;
    }

    /**
     * @param  array{rows: int, last_id: int, bytes_before: int, bytes_after: int}  $result
     */
    private function record(array $result): int
    {
        foreach (['rows', 'bytes_before', 'bytes_after'] as $key) {
            $this->totals[$key] += $result[$key];
        }

        if ($result['rows'] > 0) {
            $this->line("Slimmed {$this->totals['rows']} rows (last id {$result['last_id']})");
        }

        return $result['last_id'];
    }

    private function summarise(): void
    {
        $before = $this->totals['bytes_before'] / self::BYTES_PER_MB;
        $after = $this->totals['bytes_after'] / self::BYTES_PER_MB;

        $this->info(sprintf(
            '%s%d rows verified, meta_data %.1f MB -> %.1f MB.',
            $this->option('dry-run') ? 'DRY RUN (rolled back): ' : '',
            $this->totals['rows'],
            $before,
            $after,
        ));
    }
}
