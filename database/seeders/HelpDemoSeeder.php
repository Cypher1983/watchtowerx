<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Alert;
use App\Models\HealthLog;
use App\Models\Isp;
use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemStatusLog;
use App\Models\SecurityFinding;
use App\Models\Server;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;

/**
 * Fictional data for the help manual's screenshots (scripts/help-screenshots.cjs).
 * Only ever run against a scratch database: it never touches real records, and every
 * address uses the reserved example.test domain so nothing real appears in a picture.
 */
class HelpDemoSeeder extends Seeder
{
    public const ADMIN_EMAIL = 'demo.admin@example.test';

    public const ADMIN_PASSWORD = 'demo-password-123';

    private const RESPONSE_MS = [180, 240, 210, 320, 195, 260];

    public function run(): void
    {
        $this->call(RolePermissionSeeder::class);

        $admin = User::factory()->create([
            'name' => 'Demo Admin',
            'email' => self::ADMIN_EMAIL,
            'password' => bcrypt(self::ADMIN_PASSWORD),
        ]);
        $admin->assignRole('admin');

        $isp = Isp::factory()->create(['name' => 'Northwind Fibre', 'code' => 'NWF', 'is_active' => true]);
        $server = Server::factory()->create([
            'name' => 'web-01',
            'hostname' => 'web01.example.test',
            'ip_addresses' => ['192.0.2.10'],
        ]);

        $sites = collect([
            ['Customer portal', 'https://portal.example.test', true],
            ['Online shop', 'https://shop.example.test', true],
            ['Marketing site', 'https://www.example.test', true],
            ['Booking API', 'https://api.example.test', false],
            ['Staff intranet', 'https://intranet.example.test', true],
        ])->map(fn (array $row) => $this->site($row[0], $row[1], $row[2], $isp, $server));

        $this->history($sites);
        $this->alerts($sites);
        $this->health($sites->first());
        $this->findings($sites->first(), $server);
    }

    private function site(string $name, string $url, bool $online, Isp $isp, Server $server): MonitoredSystem
    {
        return MonitoredSystem::factory()->create([
            'name' => $name,
            'url' => $url,
            'notes' => null,
            'is_active' => true,
            'is_online' => $online,
            'http_online' => $online,
            'status' => $online ? 'Up' : 'Down',
            'last_error' => $online ? null : 'HTTP 503 Service Unavailable',
            'last_checked_at' => now()->subMinute(),
            'last_downtime_at' => $online ? null : now()->subMinutes(30),
            'isp_id' => $isp->id,
            'server_id' => $server->id,
        ]);
    }

    /** @param Collection<int, MonitoredSystem> $sites */
    private function history($sites): void
    {
        foreach ($sites as $site) {
            foreach (range(1, 24) as $hoursAgo) {
                $down = ! $site->is_online && $hoursAgo <= 1;
                $log = MonitoredSystemStatusLog::factory()->state([
                    'monitored_system_id' => $site->id,
                    'checked_at' => now()->subHours($hoursAgo),
                    'response_time' => $down ? null : self::RESPONSE_MS[$hoursAgo % count(self::RESPONSE_MS)],
                ]);
                ($down ? $log->down() : $log)->create();
            }
        }
    }

    /** @param Collection<int, MonitoredSystem> $sites */
    private function alerts($sites): void
    {
        $down = $sites->firstWhere('is_online', false);

        Alert::create(['system_id' => $down->id, 'alert_type' => 'Critical', 'message' => 'Booking API is DOWN: HTTP 503 Service Unavailable']);
        Alert::create(['system_id' => $sites[1]->id, 'alert_type' => 'Warning', 'message' => 'Certificate for shop.example.test expires in 12 days']);
        Alert::create(['system_id' => $sites[0]->id, 'alert_type' => 'Info', 'message' => 'Customer portal is back UP · down 8 min']);
    }

    private function health(MonitoredSystem $site): void
    {
        HealthLog::factory()->create([
            'monitored_system_id' => $site->id,
            'cpu_usage' => 34.5,
            'ram_usage' => 61.2,
            'disk_usage' => 48.0,
        ]);
    }

    private function findings(MonitoredSystem $site, Server $server): void
    {
        $now = now();
        $base = ['first_seen_at' => $now->copy()->subDays(3), 'last_seen_at' => $now];

        SecurityFinding::create($base + [
            'subject_type' => 'site', 'subject_id' => $site->id, 'source' => 'debug_mode',
            'fingerprint' => 'debug-mode', 'severity' => 'critical', 'title' => 'Debug mode is on in production',
            'recommendation' => 'Set APP_DEBUG=false and clear the config cache.', 'details' => [],
        ]);
        SecurityFinding::create($base + [
            'subject_type' => 'server', 'subject_id' => $server->id, 'source' => 'os_updates',
            'fingerprint' => 'security-updates', 'severity' => 'high', 'title' => '4 security updates are pending',
            'recommendation' => 'Apply the pending operating system updates.', 'details' => [],
        ]);
        SecurityFinding::create($base + [
            'subject_type' => 'server', 'subject_id' => $server->id, 'source' => 'os_updates',
            'fingerprint' => 'reboot-required', 'severity' => 'medium', 'title' => 'A reboot is required',
            'recommendation' => 'Schedule a reboot in a maintenance window.', 'details' => [],
        ]);
    }
}
