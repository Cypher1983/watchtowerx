<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * A slimmed health log would not rebuild to its original payload. Raised before
 * the chunk commits, so nothing is lost.
 */
class HealthLogSlimMismatchException extends RuntimeException
{
    public static function forLog(int $healthLogId): self
    {
        return new self("Health log {$healthLogId} would not rebuild to its original payload.");
    }
}
