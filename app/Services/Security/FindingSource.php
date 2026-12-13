<?php

declare(strict_types=1);

namespace App\Services\Security;

/**
 * Looks at the whole fleet for one kind of security problem. Every finding a
 * source no longer returns is resolved, so collect() must return all of them
 * each time, and throw rather than return a partial list when it cannot look.
 */
interface FindingSource
{
    /** Stored as security_findings.source; at most 50 characters, never renamed. */
    public function name(): string;

    /**
     * @return iterable<FindingData>
     */
    public function collect(): iterable;
}
