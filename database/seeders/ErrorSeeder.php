<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class ErrorSeeder extends Seeder
{
    public function run(): void
    {
        DB::table('errors')->insert([
            [
                'system_id' => 1,
                'error_code' => 'ERR500',
                'error_type' => 'Application',
                'error_message' => 'Unexpected exception during data sync.',
                'occurred_at' => Carbon::now()->subDays(3),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'system_id' => 2,
                'error_code' => 'DB_CONN_FAIL',
                'error_type' => 'Database',
                'error_message' => 'Database connection timeout on primary node.',
                'occurred_at' => Carbon::now()->subDays(2),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'system_id' => 3,
                'error_code' => 'NET_404',
                'error_type' => 'Network',
                'error_message' => 'API endpoint unreachable from host server.',
                'occurred_at' => Carbon::now()->subDay(),
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
    }
}
