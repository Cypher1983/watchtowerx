<?php

declare(strict_types=1);

namespace App\Jobs\Concerns;

use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Email is one of several alert channels. A mail failure (SMTP down, bad
 * address) is reported and logged, but must not stop the Telegram alert or
 * fail the job: a retry would resend every channel that already worked.
 */
trait SendsAlertEmail
{
    /** @param  string[]  $recipients */
    protected function sendAlertEmail(array $recipients, Mailable $mail, int $systemId): bool
    {
        if (! is_feature_enabled('send_monitored_site_email') || $recipients === []) {
            return false;
        }

        try {
            Mail::to($recipients)->send($mail);

            return true;
        } catch (Throwable $e) {
            report($e);
            Log::error(class_basename(static::class).': email send failed', [
                'system_id' => $systemId,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }
}
