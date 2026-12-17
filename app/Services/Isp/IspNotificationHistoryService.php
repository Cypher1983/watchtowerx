<?php

declare(strict_types=1);

namespace App\Services\Isp;

use App\Models\Isp;
use App\Models\IspNotification;
use App\Models\MonitoredSystem;

/**
 * The outage emails to one ISP for its page's Notifications tab: the newest
 * first, with how many went out this month.
 */
class IspNotificationHistoryService
{
    /** Rows shown; the rest stay in the table. */
    public const MAX_ITEMS = 50;

    private const CHANNEL_LABELS = [
        IspNotification::CHANNEL_MAIL_APP => 'Opened in a mail app',
        IspNotification::CHANNEL_APP => 'Sent by WatchTowerX',
    ];

    /**
     * @return array{items: list<array<string, mixed>>, total: int, this_month: int}
     */
    public function forIsp(Isp $isp): array
    {
        $items = $isp->notifications()
            ->with(['monitoredSystem:id,name,deleted_at', 'sites' => fn ($query) => $query->select(['monitored_systems.id', 'name', 'deleted_at'])->orderBy('monitored_systems.id'), 'server:id,name,deleted_at', 'sentBy:id,name'])
            ->latest('id')
            ->limit(self::MAX_ITEMS)
            ->get()
            ->map(fn (IspNotification $notification) => [
                'id' => $notification->id,
                'created_at' => $notification->created_at->toIso8601String(),
                'outage_started_at' => $notification->outage_started_at?->toIso8601String(),
                'site' => $notification->monitoredSystem === null ? null : [
                    'id' => $notification->monitoredSystem->id,
                    'name' => $notification->monitoredSystem->name,
                    'deleted' => $notification->monitoredSystem->trashed(),
                ],
                // Every site of an email about several, as a server's combined alert sends.
                'sites' => $notification->sites->map(fn (MonitoredSystem $site): array => [
                    'id' => $site->id,
                    'name' => $site->name,
                    'deleted' => $site->trashed(),
                ])->values()->all(),
                'server' => $notification->server?->name,
                'channel' => $notification->channel,
                'channel_label' => self::CHANNEL_LABELS[$notification->channel] ?? $notification->channel,
                'status' => $notification->status,
                'to_email' => $notification->to_email,
                'cc' => $notification->cc ?? [],
                'subject' => $notification->subject,
                'body' => $notification->body,
                'sent_by' => $notification->sentBy?->name,
                'reference' => $notification->reference,
                'recovery_sent_at' => $notification->recovery_sent_at?->toIso8601String(),
                'error' => $notification->error,
            ])
            ->values()
            ->all();

        return [
            'items' => $items,
            'total' => $isp->notifications()->count(),
            'this_month' => $isp->notifications()->where('created_at', '>=', now()->startOfMonth())->count(),
        ];
    }
}
