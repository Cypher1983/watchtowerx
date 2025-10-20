<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\ScheduledTask;

class ClearLogFilesTaskSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        ScheduledTask::updateOrCreate(
            [
                'task_name' => 'Clear Log Files',
                'command' => 'logs:clear --keep-files'
            ],
            [
                'cron_expression' => '0 2 * * *', // Daily at 2:00 AM
                'is_enabled' => true,
                'options' => [
                    'withoutOverlapping' => true,
                    'runInBackground' => false,
                    'appendOutputTo' => storage_path('logs/scheduler.log')
                ]
            ]
        );
    }
}