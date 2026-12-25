<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\MonitoredSystem;
use App\Services\TelegramRoutingTestService;
use Illuminate\Console\Command;

class TestTelegramRouting extends Command
{
    protected $signature = 'telegram:test-routing
                            {--site= : Monitored system id for the site alert test (default: first active website)}
                            {--beacon= : Monitored system id for the beacon and resource tests (default: first active BeaconX system)}
                            {--dry-run : List where each test would go without sending anything}';

    protected $description = 'Send a marked test message per channel and per alert type, routed like the real alerts';

    public function handle(TelegramRoutingTestService $tests): int
    {
        $plan = $tests->plan($this->system('site', 'http_checks_enabled'), $this->system('beacon', 'enable_beaconx_monitoring'));
        $failed = 0;

        $rows = array_map(function (array $test) use ($tests, &$failed) {
            $result = $this->option('dry-run') || $test['off'] ? null : $tests->send($test);
            $failed += ($result !== null && ! $result['success']) ? 1 : 0;

            return [$test['test'], $test['channel'] ?? '— none —', match (true) {
                $test['off'] => 'off, not sent',
                $result === null => 'not sent (dry run)',
                $result['success'] => 'sent',
                default => 'FAILED: '.($result['error'] ?? $result['message'] ?? 'unknown'),
            }];
        }, $plan);

        $this->table(['Test', 'Channel', 'Result'], $rows);

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function system(string $option, string $flag): ?MonitoredSystem
    {
        $id = $this->option($option);

        return $id !== null
            ? MonitoredSystem::find((int) $id)
            : MonitoredSystem::where('is_active', true)->where($flag, true)->orderBy('id')->first();
    }
}
