<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Jobs\ResendTelegramMessageJob;
use App\Models\TelegramActivity;
use Illuminate\Http\RedirectResponse;

/**
 * Resend on a Telegram message that failed or was held: queued, so the page
 * answers at once and the new send shows in the log when it has gone.
 */
class ResendTelegramActivityController extends Controller
{
    public function __invoke(TelegramActivity $telegramActivity): RedirectResponse
    {
        $this->authorize('resend', $telegramActivity);

        if (! $telegramActivity->canBeResent()) {
            return back()->with('error', 'This message cannot be sent again: it was delivered, is a screenshot, or has no channel.');
        }

        ResendTelegramMessageJob::dispatch($telegramActivity);

        return back()->with('success', 'Resend queued. The new send shows in the log once it has gone.');
    }
}
