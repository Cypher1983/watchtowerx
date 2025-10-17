<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class MonitoringSeeder extends Seeder
{
    public function run(): void
    {
        // Monitored Systems
        DB::table('monitored_systems')->insert([
            ['name' => 'Website A', 'type' => 'Website', 'status' => 'Up', 'uptime_30d' => 99.8, 'last_checked' => now()],
            ['name' => 'Website B', 'type' => 'Website', 'status' => 'Down', 'uptime_30d' => 92.4, 'last_checked' => now()],
            ['name' => 'Email Server', 'type' => 'Email', 'status' => 'Warning', 'uptime_30d' => 98.1, 'last_checked' => now()],
        ]);

        // Uptime Logs
        foreach (range(1, 10) as $i) {
            DB::table('uptime_logs')->insert([
                'system_id' => 1,
                'log_date' => Carbon::now()->subDays(10 - $i),
                'uptime_percent' => rand(95, 100),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // Alerts
        DB::table('alerts')->insert([
            ['system_id' => 2, 'alert_type' => 'Critical', 'message' => 'Website B is down', 'created_at' => now(), 'updated_at' => now()],
            ['system_id' => 3, 'alert_type' => 'Warning', 'message' => 'Email server delay detected', 'created_at' => now(), 'updated_at' => now()],
        ]);

        // Email Processing
        foreach (range(1, 10) as $i) {
            DB::table('email_processings')->insert([
                'process_date' => Carbon::now()->subDays(10 - $i),
                'emails_processed' => rand(1000, 2500),
                'hour'=> rand(0, 23),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // Telegram Activity
        foreach (range(1, 5) as $i) {
            DB::table('telegram_activities')->insert([
                'mesage_text' => "Test alert message {$i}",
                'sent_at' => now()->subMinutes($i * 5),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
}
