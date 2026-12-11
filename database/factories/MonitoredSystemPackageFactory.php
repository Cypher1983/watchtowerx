<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemPackage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MonitoredSystemPackage>
 */
class MonitoredSystemPackageFactory extends Factory
{
    public function definition(): array
    {
        return [
            'monitored_system_id' => MonitoredSystem::factory(),
            'name' => $this->faker->unique()->slug(2).'/'.$this->faker->slug(1),
            'version' => 'v'.$this->faker->numerify('#.#.#'),
            'first_seen_at' => now(),
            'last_seen_at' => now(),
            'removed_at' => null,
        ];
    }
}
