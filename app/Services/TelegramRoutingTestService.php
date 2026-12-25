<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\TelegramAlertType;
use App\Models\EmailMailbox;
use App\Models\MonitoredSystem;
use App\Models\TelegramConfig;
use App\Services\MonitoredSystemServices\AlertChannelResolver;
use App\Services\MonitoredSystemServices\AlertPolicy;

/**
 * Test messages that check each kind of alert reaches the channel it should: one
 * per active channel, one per alert type routed exactly as the real alerts are,
 * and one per active mailbox rule. Sends only Telegram messages — no
 * alert history, emails or status changes.
 */
class TelegramRoutingTestService
{
    public function __construct(
        private readonly TelegramService $telegram,
        private readonly AlertChannelResolver $channels,
        private readonly TelegramAlertRouter $router,
        private readonly AlertPolicy $policy,
    ) {}

    /**
     * @return list<array{test: string, channel: ?string, detail: string, off: bool}> off: the type is not sent on Telegram
     */
    public function plan(?MonitoredSystem $site, ?MonitoredSystem $beaconSystem): array
    {
        $tests = TelegramConfig::active()->orderBy('name')->get()
            ->map(fn (TelegramConfig $channel) => [
                'test' => 'Channel check',
                'channel' => $channel->name,
                'detail' => "This is the {$channel->name} channel.",
                'off' => false,
            ])->all();

        if ($site !== null) {
            $tests[] = $this->alertTest('🚨 Site Down Alert', TelegramAlertType::Outages, $site, "{$site->name} ({$site->url}) would be reported down here.");
            $tests[] = $this->alertTest('⏳ Expiry Warning', TelegramAlertType::Expiry, $site, "{$site->name}'s certificate or domain would be reported here before it expires.");
        }

        if ($beaconSystem !== null) {
            $tests[] = $this->alertTest('📡 Beacon Silent Alert', TelegramAlertType::BeaconSilent, $beaconSystem, "{$beaconSystem->name} would be reported here when its BeaconX agent goes silent.");
            $tests[] = $this->alertTest('📈 Resource Threshold Alert', TelegramAlertType::Resources, $beaconSystem, "{$beaconSystem->name} would be reported here when CPU, RAM or disk crosses a threshold.");
            $tests[] = $this->alertTest('🗄️ Queue and Database Alert', TelegramAlertType::Workload, $beaconSystem, "{$beaconSystem->name} would be reported here when its database or queue is in trouble.");
            $tests[] = $this->alertTest('⏰ Cron Job Alert', TelegramAlertType::CronProblems, $beaconSystem, "{$beaconSystem->name}'s failed and overdue cron jobs would be reported here.");
            $tests[] = $this->alertTest('✅ Cron Job Succeeded', TelegramAlertType::CronSuccesses, $beaconSystem, "{$beaconSystem->name}'s cron jobs that announce a success would do so here.");
        }

        foreach (TelegramAlertType::cases() as $type) {
            if (! $type->isAboutSystem()) {
                $tests[] = [
                    'test' => $type->label(),
                    'channel' => $this->router->channelFor($type),
                    'detail' => "{$type->label()} messages would be sent here.",
                    'off' => $this->router->isOff($type),
                ];
            }
        }

        foreach (EmailMailbox::active()->orderBy('name')->get() as $mailbox) {
            foreach ($mailbox->routingRules()->active()->with('telegramConfig')->get() as $rule) {
                $channel = $rule->telegramConfig;

                $tests[] = [
                    'test' => "📧 Email rule \"{$rule->name}\" ({$mailbox->name})",
                    'channel' => $channel?->is_active ? $channel->name : null,
                    'detail' => "Emails from the {$mailbox->name} mailbox matching \"{$rule->name}\" would be forwarded here.",
                    'off' => false,
                ];
            }
        }

        return $tests;
    }

    /**
     * @param  array{test: string, channel: ?string, detail: string, off: bool}  $test
     * @return array<string, mixed> the Telegram result
     */
    public function send(array $test): array
    {
        $e = fn (string $text) => $this->telegram->escapeMarkdownV2($text);

        $message = ">🧪 *TEST — please ignore*\n\n"
            .'*'.$e($test['test']).'*'."\n"
            .$e($test['detail'])."\n\n"
            .'_'.$e("Sent by WatchTowerX to confirm this reaches the {$test['channel']} channel.").'_';

        return $this->telegram->sendMessageByConfig($test['channel'], $message);
    }

    /**
     * @return array{test: string, channel: ?string, detail: string, off: bool}
     */
    private function alertTest(string $title, TelegramAlertType $type, MonitoredSystem $system, string $detail): array
    {
        $off = $this->router->isOff($type, $this->policy->environmentOf($system));

        return ['test' => $title, 'channel' => $off ? null : $this->channels->nameFor($system, $type), 'detail' => $detail, 'off' => $off];
    }
}
