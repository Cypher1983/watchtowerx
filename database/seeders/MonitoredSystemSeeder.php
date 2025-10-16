<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\MonitoredSystem;

class MonitoredSystemSeeder extends Seeder
{
    public function run(): void
    {
        $systems = [
            [
                'id' => 1,
                'name' => 'Blackboard BI',
                'url' => 'https://blackboardbi.com',
                'type' => 'Website',
                'status' => 'Up',
                'uptime_30d' => null,
                'notes' => null,
                'is_active' => 1,
                'is_online' => 1,
                'last_checked_at' => null,
                'last_downtime_at' => null,
                'consecutive_failures' => 0,
                'response_times' => null,
            ],
            [
                'id' => 2,
                'name' => 'QYT - Training & Business Solutions',
                'url' => 'https://qyt.co.za',
                'type' => 'Website',
                'status' => 'Up',
                'uptime_30d' => null,
                'notes' => null,
                'is_active' => 1,
                'is_online' => 1,
                'last_checked_at' => null,
                'last_downtime_at' => null,
                'consecutive_failures' => 0,
                'response_times' => null,
            ],
            [
                'id' => 3,
                'name' => 'Consulteaze',
                'url' => 'https://www.consulteaze.com',
                'type' => 'Website',
                'status' => 'Up',
                'uptime_30d' => null,
                'notes' => null,
                'is_active' => 1,
                'is_online' => 1,
                'last_checked_at' => null,
                'last_downtime_at' => null,
                'consecutive_failures' => 0,
                'response_times' => null,
            ],
            [
                'id' => 4,
                'name' => '360 Solutions Business Performance',
                'url' => 'https://360solution.co.za',
                'type' => 'Website',
                'status' => 'Up',
                'uptime_30d' => null,
                'notes' => null,
                'is_active' => 1,
                'is_online' => 1,
                'last_checked_at' => null,
                'last_downtime_at' => null,
                'consecutive_failures' => 0,
                'response_times' => null,
            ],
            [
                'id' => 5,
                'name' => 'Syncix',
                'url' => 'https://syncix.consulteaze.com',
                'type' => 'Website',
                'status' => 'Up',
                'uptime_30d' => null,
                'notes' => null,
                'is_active' => 1,
                'is_online' => 1,
                'last_checked_at' => null,
                'last_downtime_at' => null,
                'consecutive_failures' => 0,
                'response_times' => null,
            ],
            [
                'id' => 6,
                'name' => 'CIBC-NBC',
                'url' => 'https://cibc.nbc.org.za',
                'type' => 'Website',
                'status' => 'Up',
                'uptime_30d' => null,
                'notes' => null,
                'is_active' => 1,
                'is_online' => 1,
                'last_checked_at' => null,
                'last_downtime_at' => null,
                'consecutive_failures' => 0,
                'response_times' => null,
            ],
            [
                'id' => 7,
                'name' => 'Sanral TipOffs',
                'url' => 'https://tipoffs.sanral.co.za/',
                'type' => 'Website',
                'status' => 'Up',
                'uptime_30d' => null,
                'notes' => null,
                'is_active' => 1,
                'is_online' => 1,
                'last_checked_at' => null,
                'last_downtime_at' => null,
                'consecutive_failures' => 0,
                'response_times' => null,
            ],
        ];

        foreach ($systems as $system) {
            MonitoredSystem::updateOrCreate(['id' => $system['id']], $system);
        }
    }
}
