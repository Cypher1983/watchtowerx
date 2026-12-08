<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\AlertSound;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<AlertSound>
 */
class AlertSoundFactory extends Factory
{
    private const SIZE_BYTES = 2048;

    public function definition(): array
    {
        return [
            'name' => ucfirst($this->faker->words(2, true)),
            'path' => 'alert-sounds/'.Str::uuid().'.mp3',
            'mime_type' => 'audio/mpeg',
            'size_bytes' => self::SIZE_BYTES,
        ];
    }
}
