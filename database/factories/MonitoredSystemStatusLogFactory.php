<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemStatusLog;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MonitoredSystemStatusLog>
 */
class MonitoredSystemStatusLogFactory extends Factory
{
    public function definition(): array
    {
        return [
            'monitored_system_id' => MonitoredSystem::factory(),
            'status' => 'Up',
            'checked_at' => now(),
            'response_time' => $this->faker->numberBetween(50, 800),
            'status_code' => 200,
            'source' => 'http',
        ];
    }

    public function down(?int $statusCode = 503): static
    {
        return $this->state(fn () => [
            'status' => 'Down',
            'status_code' => $statusCode,
            'response_time' => null,
        ]);
    }

    public function beacon(): static
    {
        return $this->state(fn () => [
            'source' => 'beacon',
            'status_code' => null,
            'response_time' => null,
        ]);
    }
}
