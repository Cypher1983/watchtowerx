<?php

declare(strict_types=1);

namespace App\Services\Security;

use App\Models\SecurityFinding;
use Carbon\CarbonInterface;
use Illuminate\Container\Attributes\Tag;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Runs every finding source and records what each saw: new findings open,
 * findings seen again are refreshed (reopened if they had been resolved) and
 * open findings a source no longer returns are resolved. Rows are never deleted.
 */
class SecurityFindingService
{
    /** Sources are tagged with this in AppServiceProvider::register(). */
    public const SOURCE_TAG = 'security.finding-sources';

    /** When evaluate() last ran, so a page can tell "nothing found" from "never checked". */
    public const EVALUATED_AT_CACHE_KEY = 'security-findings:evaluated-at';

    private const MAX_FINGERPRINT_LENGTH = 191;

    private const MAX_TITLE_LENGTH = 255;

    /** Rows whose last_seen_at alone changes are touched together, this many at a time. */
    private const TOUCH_CHUNK = 500;

    /**
     * @param  iterable<FindingSource>  $sources
     */
    public function __construct(
        #[Tag(self::SOURCE_TAG)]
        private readonly iterable $sources,
    ) {}

    /**
     * A source that throws is skipped and its findings are left as they were,
     * so a lookup that fails never resolves what it could not check.
     *
     * @return array{opened: int, reopened: int, resolved: int, failed: list<string>}
     */
    public function evaluate(): array
    {
        $totals = ['opened' => 0, 'reopened' => 0, 'resolved' => 0, 'failed' => []];
        $now = now();

        foreach ($this->sources as $source) {
            try {
                $findings = [...$source->collect()];
            } catch (Throwable $e) {
                Log::error('Security finding source failed', [
                    'source' => $source->name(),
                    'error' => $e->getMessage(),
                ]);
                $totals['failed'][] = $source->name();

                continue;
            }

            $counts = $this->sync($source->name(), $findings, $now);

            foreach (['opened', 'reopened', 'resolved'] as $key) {
                $totals[$key] += $counts[$key];
            }
        }

        Cache::forever(self::EVALUATED_AT_CACHE_KEY, $now->toIso8601String());

        return $totals;
    }

    /**
     * Records one source's complete list of findings as seen at $seenAt.
     *
     * @param  list<FindingData>  $findings
     * @return array{opened: int, reopened: int, resolved: int}
     */
    public function sync(string $source, array $findings, CarbonInterface $seenAt): array
    {
        return DB::transaction(function () use ($source, $findings, $seenAt): array {
            $existing = SecurityFinding::query()
                ->where('source', $source)
                ->lockForUpdate()
                ->get()
                ->keyBy(fn (SecurityFinding $finding) => $this->key($finding->subject_type, $finding->subject_id, $finding->fingerprint));

            $counts = ['opened' => 0, 'reopened' => 0, 'resolved' => 0];
            $seen = [];
            $touch = [];

            foreach ($findings as $finding) {
                $fingerprint = $this->fingerprint($finding->fingerprint);
                $key = $this->key($finding->subjectType(), (int) $finding->subject->getKey(), $fingerprint);

                if (isset($seen[$key])) {
                    continue;
                }

                $seen[$key] = true;
                $attributes = [
                    'severity' => $finding->severity,
                    'title' => mb_substr($finding->title, 0, self::MAX_TITLE_LENGTH),
                    'recommendation' => $finding->recommendation,
                    'details' => $finding->details === [] ? null : $finding->details,
                    'last_seen_at' => $seenAt,
                ];
                $row = $existing->get($key);

                if ($row === null) {
                    SecurityFinding::create($attributes + [
                        'subject_type' => $finding->subjectType(),
                        'subject_id' => $finding->subject->getKey(),
                        'source' => $source,
                        'fingerprint' => $fingerprint,
                        'first_seen_at' => $seenAt,
                    ]);
                    $counts['opened']++;

                    continue;
                }

                if (! $row->isOpen()) {
                    $row->update($attributes + [
                        'resolved_at' => null,
                        'reopened_count' => $row->reopened_count + 1,
                        'alerted_at' => null,
                    ]);
                    $counts['reopened']++;

                    continue;
                }

                $row->fill($attributes);

                if (array_keys($row->getDirty()) === ['last_seen_at']) {
                    $touch[] = $row->id;
                } else {
                    $row->save();
                }
            }

            foreach (array_chunk($touch, self::TOUCH_CHUNK) as $ids) {
                SecurityFinding::whereKey($ids)->update(['last_seen_at' => $seenAt]);
            }

            $gone = $existing
                ->filter(fn (SecurityFinding $row, string $key) => $row->isOpen() && ! isset($seen[$key]))
                ->modelKeys();

            if ($gone !== []) {
                $counts['resolved'] = SecurityFinding::whereKey($gone)->update(['resolved_at' => $seenAt]);
            }

            return $counts;
        });
    }

    private function key(string $subjectType, int $subjectId, string $fingerprint): string
    {
        return "{$subjectType}|{$subjectId}|{$fingerprint}";
    }

    /**
     * Fingerprints built from long names (an advisory id plus a package) are
     * hashed rather than cut, so two long ones never collide on a shared prefix.
     */
    private function fingerprint(string $fingerprint): string
    {
        return mb_strlen($fingerprint) <= self::MAX_FINGERPRINT_LENGTH
            ? $fingerprint
            : 'sha1:'.sha1($fingerprint);
    }
}
