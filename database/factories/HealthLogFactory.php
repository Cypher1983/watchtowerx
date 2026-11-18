<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\HealthLog;
use App\Models\MonitoredSystem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<HealthLog>
 */
class HealthLogFactory extends Factory
{
    public function definition(): array
    {
        return [
            'monitored_system_id' => MonitoredSystem::factory(),
            'cpu_usage' => $this->faker->randomFloat(2, 0, 100),
            'ram_usage' => $this->faker->randomFloat(2, 0, 100),
            'disk_usage' => $this->faker->randomFloat(2, 0, 100),
            'status' => 'healthy',
            'meta_data' => [
                'failed_jobs' => 0,
                'pending_jobs' => 0,
                'processed_jobs_today' => 0,
                'uptime' => $this->faker->numberBetween(60, 5_000_000),
                'network' => null,
                'disk_io' => null,
                'logs' => [],
                'sessions' => null,
                'database' => [],
                'cache' => [],
                'avg_response_time' => null,
                'security' => [],
                'runtime' => [],
                'timestamp' => now()->toISOString(),
            ],
        ];
    }
}
