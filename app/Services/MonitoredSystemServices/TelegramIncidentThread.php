<?php

declare(strict_types=1);

namespace App\Services\MonitoredSystemServices;

use App\Models\MonitoredSystem;
use App\Models\TelegramIncidentPost;
use App\Services\TelegramService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * One Telegram thread per site outage: the down alert is the post, reminders
 * reply to it and the recovery replies to it and edits it to say recovered.
 * A combined alert for several sites on one server is the post of each.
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
     * The one post every one of these sites' current outages shares in this
     * channel (a combined server alert), or null when they don't share one.
     *
     * @param  Collection<int, MonitoredSystem>  $sites
     */
    public function sharedPostId(Collection $sites, ?string $channel): ?int
    {
        $ids = $sites->map(fn (MonitoredSystem $site) => $this->openPost($site, $channel)?->telegram_message_id)->unique()->values();

        return $ids->count() === 1 && is_int($ids->first()) ? $ids->first() : null;
    }

    /**
     * Keeps a down alert that got through as its outage's post; posts still
     * open from earlier outages are closed.
     *
     * @param  array<string, mixed>  $result  TelegramService's answer to the send
     */
    public function start(MonitoredSystem $site, ?string $channel, array $result): void
    {
        $this->startAll(new Collection([$site]), $channel, $result);
    }

    /**
     * Keeps a combined alert that got through as the post of each site's
     * outage: one row per site, all with the same message.
     *
     * @param  Collection<int, MonitoredSystem>  $sites
     * @param  array<string, mixed>  $result  TelegramService's answer to the send
     */
    public function startAll(Collection $sites, ?string $channel, array $result): void
    {
        $messageId = $result['response']['result']['message_id'] ?? null;

        if ($channel === null || ($result['success'] ?? false) !== true || ! is_int($messageId)) {
            return;
        }

        $activityId = is_int($result['activity_id'] ?? null) ? $result['activity_id'] : null;

        DB::transaction(function () use ($sites, $channel, $messageId, $activityId): void {
            foreach ($sites as $site) {
                $site->telegramIncidentPosts()->open()->update(['closed_at' => now()]);
                $site->telegramIncidentPosts()->create([
                    'channel' => $channel,
                    'telegram_message_id' => $messageId,
                    'telegram_activity_id' => $activityId,
                    'down_at' => $site->last_downtime_at ?? now(),
                ]);
            }
        });
    }

    /**
     * Closes the post and edits it to say the site recovered.
     */
    public function recover(TelegramIncidentPost $post, MonitoredSystem $site): void
    {
        $this->recoverAll([[$post, $site]]);
    }

    /**
     * Closes these posts and edits each message once: a site's own post gets
     * a recovered title; in a post several sites share, each recovered site's
     * line is ticked, and the title says recovered once the last one is back.
     * Each close is a conditional update, so two workers edit a post once.
     *
     * @param  list<array{0: TelegramIncidentPost, 1: MonitoredSystem}>  $recoveries
     */
    public function recoverAll(array $recoveries): void
    {
        $claimed = array_filter(
            $recoveries,
            fn (array $recovery): bool => TelegramIncidentPost::query()->whereKey($recovery[0]->id)->open()->update(['closed_at' => now()]) === 1,
        );

        $byMessage = collect($claimed)->groupBy(fn (array $recovery): string => $recovery[0]->channel.'#'.$recovery[0]->telegram_message_id);

        foreach ($byMessage as $group) {
            $this->edit($group->all());
        }
    }

    /**
     * @param  list<array{0: TelegramIncidentPost, 1: MonitoredSystem}>  $group  recoveries of one message
     */
    private function edit(array $group): void
    {
        [$post, $site] = $group[0];
        $text = $post->activity?->message_text;

        if ($text === null) {
            return;
        }

        $sameMessage = TelegramIncidentPost::query()
            ->where('channel', $post->channel)
            ->where('telegram_message_id', $post->telegram_message_id);

        if ((clone $sameMessage)->count() === 1) {
            $text = $this->messages->recovered($text, $site, $post->down_at);
        } else {
            foreach ($group as [, $recovered]) {
                $text = $this->messages->tickRecovered($text, $recovered);
            }
            if (! (clone $sameMessage)->open()->exists()) {
                $text = $this->messages->allRecovered($text, $post->down_at);
            }
        }

        $result = $this->telegram->editMessageTextByConfig($post->channel, $post->telegram_message_id, $text);

        // The next edit of a shared post starts from this text.
        if (($result['success'] ?? false) === true && is_int($result['activity_id'] ?? null)) {
            (clone $sameMessage)->update(['telegram_activity_id' => $result['activity_id']]);
        }
    }
}
