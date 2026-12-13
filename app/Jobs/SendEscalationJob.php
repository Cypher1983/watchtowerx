<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Mail\SiteEscalationAlert;
use App\Models\Alert;
use App\Models\MonitoredSystem;
use App\Models\User;
use App\Services\MonitoredSystemServices\EscalationService;
use App\Services\SystemServices\TimezoneService;
use App\Services\TelegramAlertButtons;
use App\Services\TelegramLinkService;
use App\Services\TelegramService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Pages each person on call about an outage nobody acknowledged: a private
 * Telegram message from the linking bot, with the Acknowledge button, to those
 * who linked Telegram, and an email. Never silenced by quiet hours: a page that
 * does not ring is no page.
 */
class SendEscalationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 120;

    public int $backoff = 30;

    public function __construct(
        private readonly MonitoredSystem $system,
        private readonly int $minutes,
    ) {}

    public function handle(
        EscalationService $escalation,
        TelegramService $telegram,
        TelegramLinkService $links,
        TelegramAlertButtons $buttons,
    ): void {
        $system = $this->system->fresh();

        // Back up or acknowledged since the claim: nobody needs paging.
        if ($system === null || $system->is_online !== false || $system->isOutageAcknowledged()) {
            return;
        }

        $people = $escalation->onCallFor($system);

        if ($people->isEmpty()) {
            Alert::create([
                'system_id' => $system->id,
                'alert_type' => 'Warning',
                'message' => "Escalation: down {$this->minutes} min unacknowledged, but nobody is on call.",
            ]);

            return;
        }

        $reached = collect()
            ->merge(is_feature_enabled('send_monitored_site_notifications') ? $this->sendTelegram($system, $people, $telegram, $links, $buttons) : [])
            ->merge(is_feature_enabled('send_monitored_site_email') ? $this->sendEmail($system, $people) : [])
            ->unique()
            ->values();

        Alert::create([
            'system_id' => $system->id,
            'alert_type' => 'Critical',
            'message' => "Escalation: down {$this->minutes} min unacknowledged; paged "
                .($reached->isEmpty() ? 'nobody (no channel reached the people on call)' : $reached->implode(', ')).'.',
        ]);
    }

    /**
     * @param  Collection<int, User>  $people
     * @return list<string> the names reached
     */
    private function sendTelegram(MonitoredSystem $system, Collection $people, TelegramService $telegram, TelegramLinkService $links, TelegramAlertButtons $buttons): array
    {
        $bot = $links->linkBot();
        $linked = $people->filter(fn (User $user) => $user->telegram_user_id !== null);

        if ($bot === null || $linked->isEmpty()) {
            return [];
        }

        $message = ">──────────────────────\n>⏫ *Outage not acknowledged*\n>──────────────────────\n\n".
            '*Site*: '.$telegram->escapeMarkdownV2($system->name)."\n".
            '*Down for*: '.$telegram->escapeMarkdownV2("{$this->minutes}+ minutes")."\n".
            '*Down since*: '.$telegram->escapeMarkdownV2(TimezoneService::formatForTelegram($system->last_downtime_at))."\n\n".
            $telegram->escapeMarkdownV2('You are on call and nobody has acknowledged it yet.');

        $reached = [];

        foreach ($linked as $user) {
            $result = $telegram->sendMessage(
                $bot->bot_token,
                (string) $user->telegram_user_id,
                $message,
                'MarkdownV2',
                true,
                $bot->name,
                replyMarkup: $buttons->forSite($system, $bot->name),
            );

            if ($result['success']) {
                $reached[] = $user->name;
            } else {
                Log::warning('SendEscalationJob: Telegram page failed', ['system_id' => $system->id, 'user_id' => $user->id, 'error' => $result['error'] ?? 'Unknown error']);
            }
        }

        return $reached;
    }

    /**
     * @param  Collection<int, User>  $people
     * @return list<string> the names reached
     */
    private function sendEmail(MonitoredSystem $system, Collection $people): array
    {
        $reached = [];

        foreach ($people->filter(fn (User $user) => filled($user->email)) as $user) {
            try {
                Mail::to($user->email)->send(new SiteEscalationAlert($system, $this->minutes));
                $reached[] = $user->name;
            } catch (\Exception $e) {
                Log::warning('SendEscalationJob: email page failed', ['system_id' => $system->id, 'user_id' => $user->id, 'error' => $e->getMessage()]);
            }
        }

        return $reached;
    }
}
