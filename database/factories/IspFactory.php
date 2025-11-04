<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Isp>
 */
class IspFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => $this->faker->company(),
            'code' => strtoupper($this->faker->unique()->lexify('???')),
            'country_id' => null,
            'country_name' => $this->faker->country(),
            'website' => $this->faker->url(),
            'notes' => $this->faker->sentence(),
            'contact_email' => $this->faker->email(),
            'contact_phone' => $this->faker->phoneNumber(),
            'info_email' => $this->faker->email(),
            'info_phone' => $this->faker->phoneNumber(),
            'sales_email' => $this->faker->email(),
            'sales_phone' => $this->faker->phoneNumber(),
            'support_email' => $this->faker->email(),
            'support_phone' => $this->faker->phoneNumber(),
            'is_active' => $this->faker->boolean(),
        ];
    }
}
