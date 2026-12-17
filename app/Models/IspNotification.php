<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * One outage email to an ISP. History: never updated except to add what came
 * of it (message id, reference, recovery, error), never deleted.
 *
 * @property int $id
 * @property int $isp_id
 * @property int|null $monitored_system_id the site, when the email is about one
 * @property int|null $server_id
 * @property Carbon|null $outage_started_at
 * @property string $channel
 * @property string $status
 * @property string $to_email
 * @property list<string>|null $cc
 * @property string $subject
 * @property string|null $body
 * @property int|null $sent_by_user_id
 * @property string|null $message_id
 * @property string|null $reference
 * @property Carbon|null $recovery_sent_at
 * @property string|null $error
 * @property Carbon $created_at
 */
class IspNotification extends Model
{
    /** Opened as a draft in someone's own mail app (the Email ISP link); whether it was sent is not known. */
    public const CHANNEL_MAIL_APP = 'mail_app';

    /** Sent by WatchTowerX itself, through its mail settings. */
    public const CHANNEL_APP = 'app';

    public const STATUS_DRAFTED = 'drafted';

    /** Waiting for the queue to send it. */
    public const STATUS_QUEUED = 'queued';

    /** Claimed by the job; stays so if the worker dies mid-send, as it may have gone out. */
    public const STATUS_SENDING = 'sending';

    public const STATUS_SENT = 'sent';

    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'isp_id',
        'monitored_system_id',
        'server_id',
        'outage_started_at',
        'channel',
        'status',
        'to_email',
        'cc',
        'subject',
        'body',
        'sent_by_user_id',
        'message_id',
        'reference',
        'recovery_sent_at',
        'error',
    ];

    protected $casts = [
        'outage_started_at' => 'datetime',
        'cc' => 'array',
        'recovery_sent_at' => 'datetime',
    ];

    /** @return BelongsTo<Isp, $this> */
    public function isp(): BelongsTo
    {
        return $this->belongsTo(Isp::class)->withTrashed();
    }

    /** @return BelongsTo<MonitoredSystem, $this> */
    public function monitoredSystem(): BelongsTo
    {
        return $this->belongsTo(MonitoredSystem::class)->withTrashed();
    }

    /**
     * Every site the email is about, with the outage it covers
     * (pivot outage_started_at): one for a single site's email, several for
     * a server's.
     *
     * @return BelongsToMany<MonitoredSystem, $this>
     */
    public function sites(): BelongsToMany
    {
        return $this->belongsToMany(MonitoredSystem::class, 'isp_notification_sites')
            ->withPivot('outage_started_at')
            ->withTrashed();
    }

    /** @return BelongsTo<Server, $this> */
    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class)->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function sentBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by_user_id');
    }
}
