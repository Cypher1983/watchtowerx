<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\ScheduledTask;

class ScheduledTaskSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        ScheduledTask::insert([
            [
                'task_name' => 'Monitor URLs',
                'command' => 'monitor:urls',
                'cron_expression' => '*/2 * * * *',
                'is_enabled' => true,
                'options' => json_encode([
                    'withoutOverlapping' => true,
                    'runInBackground' => true,
                    'appendOutputTo' => storage_path('logs/monitor.log'),
                ]),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'task_name' => 'Check Heartbeats',
                'command' => 'app:check-heartbeats',
                'cron_expression' => '*/2 * * * *',
                'is_enabled' => true,
                'options' => json_encode([
                    'withoutOverlapping' => true,
                    'runInBackground' => true,
                    'appendOutputTo' => storage_path('logs/monitor.log'),
                ]),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'task_name' => 'Monitor RASupport Email',
                'command' => 'email:monitor-ra-support-email',
                'cron_expression' => '*/2 * * * *',
                'is_enabled' => true,
                'options' => json_encode([
                    'withoutOverlapping' => true,
                    'runInBackground' => true,
                    'appendOutputTo' => storage_path('logs/monitor.log'),
                ]),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'task_name' => 'Monitor Sanral Email',
                'command' => 'email:monitor-sanral-email',
                'cron_expression' => '*/2 * * * *',
                'is_enabled' => true,
                'options' => json_encode([
                    'withoutOverlapping' => true,
                    'runInBackground' => true,
                    'appendOutputTo' => storage_path('logs/monitor.log'),
                ]),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'task_name' => 'Clear Logs',
                'command' => 'log:clear',
                'cron_expression' => '0 2 * * 0', // Sundays at 2:00 AM
                'is_enabled' => false,
                'options' => json_encode([]),
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
    }
}
