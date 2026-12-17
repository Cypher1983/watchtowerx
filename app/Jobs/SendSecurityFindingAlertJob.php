<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\SecurityFinding;
use App\Models\TelegramConfig;
use App\Services\Security\SecurityFindingAlertMessage;
use App\Services\SystemServices\ConfigService;
use App\Services\TelegramService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Sends one Telegram message to the monitoring channel about new high and
 * critical security findings, without a sound: they need attention, not a
 * wake-up. A failed send is in the Telegram activity log, to resend.
 */
class SendSecurityFindingAlertJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 60;

    /**
     * @param  list<int>  $findingIds  claimed by SecurityFindingAlertService
     */
    public function __construct(
        public readonly array $findingIds,
    ) {}

    public function handle(SecurityFindingAlertMessage $messages, TelegramService $telegram): void
    {
        if (! is_feature_enabled('security_alerts')) {
            return;
        }

        // Resolved since the claim: no longer news.
        $findings = SecurityFinding::query()->whereKey($this->findingIds)->open()->with('subject')->get();

        if ($findings->isEmpty()) {
            return;
        }

        $channelId = ConfigService::get('monitoring_telegram_config_id');
        $channel = $channelId === null ? null : TelegramConfig::active()->whereKey($channelId)->value('name');

        if ($channel === null) {
            Log::warning('SendSecurityFindingAlertJob: no active monitoring channel', ['findings' => $this->findingIds]);

            return;
        }

        $result = $telegram->sendMessageByConfig($channel, $messages->telegram($findings), disableLinkPreview: true, silent: true);

        if (! $result['success']) {
            Log::error('SendSecurityFindingAlertJob: Telegram send failed', ['error' => $result['error'] ?? 'Unknown error']);
        }
    }
}
