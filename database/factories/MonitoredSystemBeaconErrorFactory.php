<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemBeaconError;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MonitoredSystemBeaconError>
 */
class MonitoredSystemBeaconErrorFactory extends Factory
{
    public function definition(): array
    {
        return [
            'monitored_system_id' => MonitoredSystem::factory(),
            'type' => 'silence',
            'message' => 'No beacon heartbeat received',
            'payload' => null,
            'consecutive_failures' => 1,
            'occurred_at' => now(),
            'resolved_at' => null,
        ];
    }

    public function silence(int $consecutiveFailures = 1): static
    {
        return $this->state(fn () => [
            'type' => 'silence',
            'consecutive_failures' => $consecutiveFailures,
        ]);
    }

    public function validationFailure(): static
    {
        return $this->state(fn () => [
            'type' => 'validation_failure',
            'message' => 'Invalid data format',
            'payload' => ['system' => []],
            'consecutive_failures' => null,
        ]);
    }

    public function resolved(): static
    {
        return $this->state(fn (array $attributes) => [
            'resolved_at' => ($attributes['occurred_at'] ?? now())->copy()->addMinutes(5),
        ]);
    }
}
