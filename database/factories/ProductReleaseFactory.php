<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ProductRelease;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductRelease>
 */
class ProductReleaseFactory extends Factory
{
    protected $model = ProductRelease::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'product' => ProductRelease::PRODUCT_PHP,
            'cycle' => '8.4',
            'latest' => '8.4.27',
            'support_ends_on' => now()->addYear()->toDateString(),
            'eol_on' => now()->addYears(2)->toDateString(),
            'eol_reached' => false,
            'fetched_at' => now(),
        ];
    }
}
