<?php

declare(strict_types=1);

namespace App\Jobs\Concerns;

use App\Models\MonitoredSystem;
use App\Services\MonitoredSystemServices\AlertPolicy;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Email is one of several alert channels. A mail failure (SMTP down, bad
 * address) is reported and logged, but must not stop the Telegram alert or
 * fail the job: a retry would resend every channel that already worked.
 * Sent only where the system's environment alerts by email (AlertPolicy).
 */
trait SendsAlertEmail
{
    /** @param  string[]  $recipients */
    protected function sendAlertEmail(array $recipients, Mailable $mail, MonitoredSystem $system): bool
    {
        if ($recipients === [] || ! app(AlertPolicy::class)->email($system)) {
            return false;
        }

        try {
            Mail::to($recipients)->send($mail);

            return true;
        } catch (Throwable $e) {
            report($e);
            Log::error(class_basename(static::class).': email send failed', [
                'system_id' => $system->id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }
}
