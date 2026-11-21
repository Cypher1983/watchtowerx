<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A message a mailbox has already handled, so it is not forwarded again while it
 * stays unseen on the server.
 */
class EmailMailboxProcessedMessage extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'email_mailbox_id',
        'message_key',
        'processed_at',
    ];

    protected $casts = [
        'processed_at' => 'datetime',
    ];

    /** @return BelongsTo<EmailMailbox, $this> */
    public function mailbox(): BelongsTo
    {
        return $this->belongsTo(EmailMailbox::class, 'email_mailbox_id');
    }
}
