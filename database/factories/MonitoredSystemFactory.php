<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\MonitoredSystem>
 */
class MonitoredSystemFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => $this->faker->company() . ' Website',
            'url' => $this->faker->url(),
            'type' => 'Website',
            'notes' => $this->faker->optional()->sentence(),
            'is_active' => $this->faker->boolean(90), // 90% chance of being active
            'status' => 'Up',
            'is_online' => true,
            'consecutive_failures' => 0,
            'isp_id' => \App\Models\Isp::factory(),
            'env_type' => $this->faker->randomElement(['Production', 'Staging', 'Development']),
        ];
    }
}
