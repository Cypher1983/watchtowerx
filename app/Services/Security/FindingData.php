<?php

declare(strict_types=1);

namespace App\Services\Security;

use App\Models\MonitoredSystem;
use App\Models\SecurityFinding;
use App\Models\Server;
use InvalidArgumentException;

/**
 * One finding as a source sees it now. The fingerprint tells findings of one
 * source and subject apart (a package and advisory, a product), so the same
 * problem lands on the same row run after run.
 */
final readonly class FindingData
{
    /**
     * @param  array<string, mixed>  $details
     */
    public function __construct(
        public MonitoredSystem|Server $subject,
        public string $fingerprint,
        public string $severity,
        public string $title,
        public ?string $recommendation = null,
        public array $details = [],
    ) {
        if (! in_array($severity, SecurityFinding::SEVERITIES, true)) {
            throw new InvalidArgumentException("Unknown severity [{$severity}].");
        }
    }

    public function subjectType(): string
    {
        return $this->subject->getMorphClass();
    }
}
