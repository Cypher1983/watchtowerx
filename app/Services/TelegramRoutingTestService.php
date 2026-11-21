<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\EmailMailbox;
use App\Models\MonitoredSystem;
use App\Models\TelegramConfig;
use App\Services\MonitoredSystemServices\AlertChannelResolver;

/**
 * Test messages that check each kind of alert reaches the channel it should: one
 * per active channel, a site, beacon and resource alert routed exactly as the real
 * alerts are, and one per active mailbox rule. Sends only Telegram messages — no
 * alert history, emails or status changes.
 */
class TelegramRoutingTestService
{
    public function __construct(
        private readonly TelegramService $telegram,
        private readonly AlertChannelResolver $channels,
    ) {}

    /**
     * @return list<array{test: string, channel: ?string, detail: string}>
     */
    public function plan(?MonitoredSystem $site, ?MonitoredSystem $beaconSystem): array
    {
        $tests = TelegramConfig::active()->orderBy('name')->get()
            ->map(fn (TelegramConfig $channel) => [
                'test' => 'Channel check',
                'channel' => $channel->name,
                'detail' => "This is the {$channel->name} channel.",
            ])->all();

        if ($site !== null) {
            $tests[] = $this->alertTest('🚨 Site Down Alert', $site, "{$site->name} ({$site->url}) would be reported down here.");
        }

        if ($beaconSystem !== null) {
            $tests[] = $this->alertTest('📡 Beacon Silent Alert', $beaconSystem, "{$beaconSystem->name} would be reported here when its BeaconX agent goes silent.");
            $tests[] = $this->alertTest('📈 Resource Threshold Alert', $beaconSystem, "{$beaconSystem->name} would be reported here when CPU, RAM or disk crosses a threshold.");
        }

        foreach (EmailMailbox::active()->orderBy('name')->get() as $mailbox) {
            foreach ($mailbox->routingRules()->active()->with('telegramConfig')->get() as $rule) {
                $channel = $rule->telegramConfig;

                $tests[] = [
                    'test' => "📧 Email rule \"{$rule->name}\" ({$mailbox->name})",
                    'channel' => $channel?->is_active ? $channel->name : null,
                    'detail' => "Emails from the {$mailbox->name} mailbox matching \"{$rule->name}\" would be forwarded here.",
                ];
            }
        }

        return $tests;
    }

    /**
     * @param  array{test: string, channel: ?string, detail: string}  $test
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
     * @return array{test: string, channel: ?string, detail: string}
     */
    private function alertTest(string $title, MonitoredSystem $system, string $detail): array
    {
        return ['test' => $title, 'channel' => $this->channels->nameFor($system), 'detail' => $detail];
    }
}
