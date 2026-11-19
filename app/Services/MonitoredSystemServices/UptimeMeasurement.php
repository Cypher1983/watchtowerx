<?php

declare(strict_types=1);

namespace App\Services\MonitoredSystemServices;

/**
 * How long a system's state was known within a window, and how much of that
 * time it was down. Measurements of adjacent windows add up exactly.
 */
final readonly class UptimeMeasurement
{
    public function __construct(
        public int $observedSeconds = 0,
        public int $downSeconds = 0,
        public int $httpDownSeconds = 0,
        public int $beaconDownSeconds = 0,
    ) {}

    public function plus(self $other): self
    {
        return new self(
            $this->observedSeconds + $other->observedSeconds,
            $this->downSeconds + $other->downSeconds,
            $this->httpDownSeconds + $other->httpDownSeconds,
            $this->beaconDownSeconds + $other->beaconDownSeconds,
        );
    }

    /**
     * Null when nothing was observed: unknown is not the same as 0% or 100%.
     */
    public function uptimePercent(): ?float
    {
        if ($this->observedSeconds === 0) {
            return null;
        }

        return round((1 - $this->downSeconds / $this->observedSeconds) * 100, 2);
    }
}
