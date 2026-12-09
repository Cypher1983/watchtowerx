<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * How loudly each environment alerts: Telegram, email, and the Ops Board TV's
 * sounds. Production alerts as before; Staging and Development start quieter,
 * by email (and on the Alerts page) only.
 */
return new class extends Migration
{
    /** As the Environment enum when this ran. */
    private const DEFAULTS = [
        'Production' => ['telegram' => true, 'email' => true, 'sound' => true],
        'Staging' => ['telegram' => false, 'email' => true, 'sound' => false],
        'Development' => ['telegram' => false, 'email' => true, 'sound' => false],
    ];

    public function up(): void
    {
        Schema::create('environment_alert_policies', function (Blueprint $table) {
            $table->id();
            $table->string('environment', 20)->unique();
            $table->boolean('telegram');
            $table->boolean('email');
            $table->boolean('sound');
            $table->timestamps();
        });

        $now = now();

        DB::table('environment_alert_policies')->insert(array_map(
            fn (string $environment, array $channels) => ['environment' => $environment, ...$channels, 'created_at' => $now, 'updated_at' => $now],
            array_keys(self::DEFAULTS),
            self::DEFAULTS,
        ));
    }

    public function down(): void
    {
        Schema::dropIfExists('environment_alert_policies');
    }
};
