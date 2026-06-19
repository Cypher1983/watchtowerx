<?php

namespace Database\Seeders;

use App\Models\AlertContact;
use Illuminate\Database\Seeder;

class AlertContactSeeder extends Seeder
{
    public function run(): void
    {
        AlertContact::firstOrCreate(
            ['email' => 'rasupport@consulteaze.com', 'monitored_system_id' => null],
            ['name' => 'RA Support', 'is_active' => true]
        );
    }
}
