<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\TelegramAlertType;
use App\Models\Alert;
use App\Models\MonitoredSystem;
use App\Services\MonitoredSystemServices\AlertChannelResolver;
use App\Services\MonitoredSystemServices\AlertPolicy;
use App\Services\SystemServices\TimezoneService;
use App\Services\TelegramService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Warns that a site's TLS certificate or domain registration expires soon, or
 * has expired: one message per site per daily check.
 */
class SendExpiryAlertJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 60;

    public int $backoff = 30;

    /** At or under this many days left the alert is recorded as critical. */
    private const CRITICAL_DAYS = 7;

    private const DATE_FORMAT = 'j M Y';

    /**
     * @param  list<array{kind: 'ssl'|'domain', name: string, days: int, expires_at: string}>  $warnings
     */
    public function __construct(
        private readonly MonitoredSystem $site,
        private readonly array $warnings,
    ) {}

    public function handle(TelegramService $telegram, AlertChannelResolver $channels, AlertPolicy $policy): void
    {
        if (! $this->site->is_active || $this->warnings === []) {
            return;
        }

        Alert::create([
            'system_id' => $this->site->id,
            'alert_type' => min(array_column($this->warnings, 'days')) <= self::CRITICAL_DAYS ? 'Critical' : 'Warning',
            'message' => 'Expiry: '.implode('; ', array_map(fn (array $w) => $this->describe($w), $this->warnings)),
        ]);

        if ($this->site->isInMaintenance() && $this->site->maintenance_suppress_alerts) {
            return;
        }

        if (! $policy->telegramFor($this->site, TelegramAlertType::Expiry)) {
            return;
        }

        $message = ">──────────────────────\n>⏳ *Expiry Warning*\n>──────────────────────\n\n".
            '*Site*: '.$telegram->escapeMarkdownV2($this->site->name)."\n".
            implode("\n", array_map(fn (array $w) => '• '.$telegram->escapeMarkdownV2($this->describe($w)), $this->warnings))."\n".
            '*Checked At*: '.$telegram->escapeMarkdownV2(TimezoneService::formatForTelegram(now()));

        $result = $telegram->sendMessageByConfig(
            $channels->nameFor($this->site, TelegramAlertType::Expiry),
            $policy->tagged($this->site, $message, $telegram),
            silent: $policy->silent($this->site),
        );

        if (! $result['success']) {
            Log::error('SendExpiryAlertJob: Telegram send failed', [
                'site_id' => $this->site->id,
                'error' => $result['error'] ?? 'Unknown error',
            ]);
        }
    }

    /**
     * @param  array{kind: 'ssl'|'domain', name: string, days: int, expires_at: string}  $warning
     */
    private function describe(array $warning): string
    {
        $what = $warning['kind'] === 'ssl'
            ? "TLS certificate for {$warning['name']}"
            : "Domain registration of {$warning['name']}";
        $date = Carbon::parse($warning['expires_at'])->format(self::DATE_FORMAT);

        return match (true) {
            $warning['days'] < 0 => "{$what} expired on {$date}",
            $warning['days'] === 0 => "{$what} expires today ({$date})",
            $warning['days'] === 1 => "{$what} expires tomorrow ({$date})",
            default => "{$what} expires in {$warning['days']} days ({$date})",
        };
    }
}
