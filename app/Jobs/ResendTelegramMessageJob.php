<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\TelegramActivity;
use App\Services\TelegramService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Sends a logged message that failed or was held again, to the same channel
 * with the same formatting. The new send is logged as a resend of the old one.
 */
class ResendTelegramMessageJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** TelegramService already retries; a second job attempt could send twice. */
    public int $tries = 1;

    public int $timeout = 60;

    private const DEFAULT_PARSE_MODE = 'MarkdownV2';

    public function __construct(
        private readonly TelegramActivity $activity,
    ) {}

    public function handle(TelegramService $telegram): void
    {
        $activity = $this->activity->fresh();

        // Someone else may have resent it while this job waited.
        if ($activity === null || ! $activity->canBeResent()) {
            return;
        }

        $telegram->sendMessageByConfig(
            $activity->channel,
            $activity->message_text,
            $activity->parse_mode ?? self::DEFAULT_PARSE_MODE,
            $activity->disable_link_preview,
            $activity->id,
        );
    }
}
