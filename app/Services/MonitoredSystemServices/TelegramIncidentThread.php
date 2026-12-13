<?php

declare(strict_types=1);

namespace App\Services\MonitoredSystemServices;

use App\Models\MonitoredSystem;
use App\Models\TelegramIncidentPost;
use App\Services\TelegramService;
use Illuminate\Support\Facades\DB;

/**
 * One Telegram thread per site outage: the down alert is the post, reminders
 * reply to it and the recovery replies to it and edits it to say recovered.
 */
class TelegramIncidentThread
{
    public function __construct(
        private readonly TelegramService $telegram,
        private readonly SiteAlertMessage $messages,
    ) {}

    /**
     * The post of the site's current outage in this channel. A post from an
     * earlier outage (its recovery never reached Telegram) is not it.
     */
    public function openPost(MonitoredSystem $site, ?string $channel): ?TelegramIncidentPost
    {
        if ($channel === null) {
            return null;
        }

        return $site->telegramIncidentPosts()->open()
            ->where('channel', $channel)
            ->when($site->last_downtime_at, fn ($query, $since) => $query->where('down_at', '>=', $since))
            ->latest('id')
            ->first();
    }

    /**
     * Keeps a down alert that got through as its outage's post; posts still
     * open from earlier outages are closed.
     *
     * @param  array<string, mixed>  $result  TelegramService's answer to the send
     */
    public function start(MonitoredSystem $site, ?string $channel, array $result): void
    {
        $messageId = $result['response']['result']['message_id'] ?? null;

        if ($channel === null || ($result['success'] ?? false) !== true || ! is_int($messageId)) {
            return;
        }

        DB::transaction(function () use ($site, $channel, $messageId, $result): void {
            $site->telegramIncidentPosts()->open()->update(['closed_at' => now()]);
            $site->telegramIncidentPosts()->create([
                'channel' => $channel,
                'telegram_message_id' => $messageId,
                'telegram_activity_id' => is_int($result['activity_id'] ?? null) ? $result['activity_id'] : null,
                'down_at' => $site->last_downtime_at ?? now(),
            ]);
        });
    }

    /**
     * Closes the post and edits its title to say the site recovered. The close
     * is a conditional update, so two workers edit it once.
     */
    public function recover(TelegramIncidentPost $post, MonitoredSystem $site): void
    {
        $claimed = TelegramIncidentPost::query()->whereKey($post->id)->open()->update(['closed_at' => now()]);
        $original = $post->activity?->message_text;

        if ($claimed === 0 || $original === null) {
            return;
        }

        $this->telegram->editMessageTextByConfig(
            $post->channel,
            $post->telegram_message_id,
            $this->messages->recovered($original, $site, $post->down_at),
        );
    }
}
