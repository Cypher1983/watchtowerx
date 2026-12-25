<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\TelegramAlertType;
use App\Mail\WorkloadAlert;
use App\Models\Alert;
use App\Models\MonitoredSystem;
use App\Services\AlertContactService;
use App\Services\MonitoredSystemServices\AlertChannelResolver;
use App\Services\MonitoredSystemServices\AlertPolicy;
use App\Services\MonitoredSystemServices\WorkloadAlertService;
use App\Services\SystemServices\TimezoneService;
use App\Services\TelegramService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * One combined alert per beacon when the app's database or job queue gets into
 * trouble, and when it is fine again.
 */
class SendWorkloadAlertJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 120;

    public int $backoff = 30;

    /**
     * @param  array{database?: mixed, pending_jobs?: mixed, failed_jobs?: mixed}  $report  The beacon's queue and database figures
     */
    public function __construct(
        private readonly MonitoredSystem $server,
        private readonly array $report,
    ) {}

    public function handle(
        WorkloadAlertService $alerts,
        TelegramService $telegram,
        AlertContactService $contacts,
        AlertChannelResolver $channels,
        AlertPolicy $policy,
    ): void {
        if (! $this->server->is_active) {
            return;
        }

        // Claimed whether or not alerts go out, so switching them back on does not replay old changes.
        ['problems' => $problems, 'recovered' => $recovered] = $alerts->claimChanges($this->server, $this->report);

        if (($problems === [] && $recovered === []) || ! $this->server->shouldSendBeaconAlerts()) {
            return;
        }

        $telegramEnabled = $policy->telegram($this->server);
        $emailEnabled = $policy->email($this->server);

        if ($policy->telegramFor($this->server, TelegramAlertType::Workload)) {
            $this->sendTelegram($telegram, $channels, $policy, $problems, $recovered);
        }

        if ($emailEnabled) {
            $this->sendEmail($contacts, $problems, $recovered);
        }

        if ($telegramEnabled || $emailEnabled) {
            Alert::create([
                'system_id' => $this->server->id,
                'alert_type' => $problems === [] ? 'Info' : 'Warning',
                'message' => 'Queue and database: '.implode('; ', array_column([...$problems, ...$recovered], 'description')),
            ]);
        }
    }

    /**
     * @param  list<array{condition: string, description: string}>  $problems
     * @param  list<array{condition: string, description: string}>  $recovered
     */
    private function sendTelegram(TelegramService $telegram, AlertChannelResolver $channels, AlertPolicy $policy, array $problems, array $recovered): void
    {
        $title = $problems === [] ? '✅ *Queue and Database Recovered*' : '🗄️ *Queue and Database Alert*';
        $lines = fn (array $items): string => implode("\n", array_map(
            fn (array $item): string => '• '.$telegram->escapeMarkdownV2(ucfirst($item['description'])),
            $items,
        ))."\n";

        $message = ">──────────────────────\n>{$title}\n>──────────────────────\n\n".
            '*Site*: '.$telegram->escapeMarkdownV2($this->server->name)."\n";

        if ($problems !== []) {
            $message .= "*Needs attention:*\n".$lines($problems);
        }

        if ($recovered !== []) {
            $message .= "*Recovered:*\n".$lines($recovered);
        }

        $message .= '*Reported At*: '.$telegram->escapeMarkdownV2(TimezoneService::formatForTelegram(now()));

        $result = $telegram->sendMessageByConfig(
            $channels->nameFor($this->server, TelegramAlertType::Workload),
            $policy->tagged($this->server, $message, $telegram),
            silent: $policy->silent($this->server),
        );

        if (! $result['success']) {
            Log::error('SendWorkloadAlertJob: Telegram send failed', [
                'server_id' => $this->server->id,
                'error' => $result['error'] ?? 'Unknown error',
            ]);
        }
    }

    /**
     * @param  list<array{condition: string, description: string}>  $problems
     * @param  list<array{condition: string, description: string}>  $recovered
     */
    private function sendEmail(AlertContactService $contacts, array $problems, array $recovered): void
    {
        $recipients = $contacts->getRecipientsForSystem($this->server)->all();

        if ($recipients === []) {
            return;
        }

        try {
            Mail::to($recipients)->send(new WorkloadAlert(
                $this->server,
                array_column($problems, 'description'),
                array_column($recovered, 'description'),
            ));
        } catch (\Exception $e) {
            Log::error('SendWorkloadAlertJob: email send failed', [
                'server_id' => $this->server->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
