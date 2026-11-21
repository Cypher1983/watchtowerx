<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Server;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Server>
 */
class ServerFactory extends Factory
{
    protected $model = Server::class;

    public function definition(): array
    {
        return [
            'name' => 'srv-'.$this->faker->unique()->bothify('??##'),
            'hostname' => $this->faker->domainName(),
            'ip_addresses' => [$this->faker->ipv4()],
            'env_type' => 'Production',
            'is_active' => true,
            'cpu_cores' => 4,
            'ram_gb' => 16,
            'disk_gb' => 200,
            'os' => 'Ubuntu',
            'os_version' => '24.04',
        ];
    }
}
