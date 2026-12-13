<?php

declare(strict_types=1);

namespace App\Services\MonitoredSystemServices;

use App\Models\MonitoredSystem;
use App\Models\TelegramIncidentPost;
use Illuminate\Support\Facades\DB;

/**
 * One Telegram thread per site outage: the down alert is the post and
 * reminders reply to it.
 */
class TelegramIncidentThread
{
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
}
