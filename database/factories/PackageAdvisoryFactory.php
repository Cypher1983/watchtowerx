<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\PackageAdvisory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PackageAdvisory>
 */
class PackageAdvisoryFactory extends Factory
{
    public function definition(): array
    {
        return [
            'advisory_id' => 'PKSA-'.$this->faker->unique()->bothify('????-????-????'),
            'package_name' => 'vendor/package',
            'title' => $this->faker->sentence(),
            'link' => 'https://github.com/advisories/'.$this->faker->bothify('GHSA-????-????-????'),
            'cve' => null,
            'affected_versions' => '<1.0.0',
            'severity' => 'medium',
            'reported_at' => now(),
            'fetched_at' => now(),
        ];
    }
}
