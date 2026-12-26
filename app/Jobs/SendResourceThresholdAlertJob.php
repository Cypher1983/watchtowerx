<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\TelegramAlertType;
use App\Mail\ResourceThresholdAlert;
use App\Models\Alert;
use App\Models\Config;
use App\Models\MonitoredSystem;
use App\Services\AlertContactService;
use App\Services\MonitoredSystemServices\AlertChannelResolver;
use App\Services\MonitoredSystemServices\AlertPolicy;
use App\Services\SystemServices\TimezoneService;
use App\Services\TelegramService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class SendResourceThresholdAlertJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 120;

    public int $backoff = 30;

    private const DEFAULT_THRESHOLDS = [50, 75, 90];

    private const METRIC_LABELS = ['cpu' => 'CPU', 'ram' => 'RAM', 'disk' => 'Disk'];

    /** After alerting, a threshold re-arms only once the metric drops this many points below it. */
    private const REARM_MARGIN_POINTS = 10;

    /** At most one alert per metric and threshold in this window, even if it re-armed. */
    private const COOLDOWN_MINUTES = 60;

    /**
     * CPU and RAM belong to the host: every app on a server reports the same
     * figures, so these latch per server and the first report alerts for all of
     * them. Disk is the volume holding each app (BeaconX's disk_path), so per app.
     */
    private const HOST_METRICS = ['cpu', 'ram'];

    /**
     * $previousMetrics is no longer used (crossings are tracked per threshold, see
     * shouldAlert()); it stays so jobs queued before a deploy still unserialize.
     */
    public function __construct(
        private readonly MonitoredSystem $server,
        private readonly array $currentMetrics,
        private readonly array $previousMetrics = [],
    ) {}

    public function handle(TelegramService $telegram, AlertContactService $contacts, AlertChannelResolver $channels): void
    {
        // Issue 5: honour per-server beacon alert toggle.
        if (! $this->server->is_active || ! $this->server->beacon_alerts_enabled) {
            return;
        }

        $policy = app(AlertPolicy::class);
        $telegramEnabled = $policy->telegram($this->server);
        $emailEnabled = $policy->email($this->server);

        if (! $telegramEnabled && ! $emailEnabled) {
            return;
        }

        $allCrossings = $this->detectCrossings();

        if (empty($allCrossings)) {
            return;
        }

        if ($policy->telegramFor($this->server, TelegramAlertType::Resources)) {
            $this->sendTelegram($telegram, $channels, $allCrossings);
        }

        if ($emailEnabled) {
            $this->sendEmail($contacts, $allCrossings);
        }

        Alert::create([
            'system_id' => $this->server->id,
            'alert_type' => 'Warning',
            'message' => 'Resource threshold crossed: '.implode(', ', array_map(
                fn ($c) => "{$c['label']} {$c['value']}% > {$c['threshold']}%",
                $allCrossings
            )),
        ]);
    }

    private function detectCrossings(): array
    {
        $crossings = [];

        foreach (self::METRIC_LABELS as $key => $label) {
            $current = (float) ($this->currentMetrics[$key] ?? 0);

            $highestCrossed = null;

            // Every threshold is evaluated (and latched), only the highest is reported.
            foreach ($this->resolveThresholds() as $threshold) {
                if ($this->shouldAlert($key, (float) $threshold, $current)) {
                    $highestCrossed = $threshold;
                }
            }

            if ($highestCrossed !== null) {
                $crossings[] = ['label' => $label, 'value' => $current, 'threshold' => $highestCrossed];
            }
        }

        return $crossings;
    }

    /**
     * Hysteresis plus cooldown: a metric bouncing around a threshold alerts once,
     * not on every upward bounce. Cache::add makes the cooldown atomic across
     * concurrently running jobs.
     */
    private function shouldAlert(string $metric, float $threshold, float $current): bool
    {
        $key = "resource-alert:{$this->latchScope($metric)}:{$metric}:{$threshold}";

        if ($current <= $threshold - self::REARM_MARGIN_POINTS) {
            Cache::forget("{$key}:latched");

            return false;
        }

        if ($current <= $threshold || Cache::has("{$key}:latched")) {
            return false;
        }

        Cache::forever("{$key}:latched", true);

        return Cache::add("{$key}:cooldown", true, now()->addMinutes(self::COOLDOWN_MINUTES));
    }

    /** The assigned server for host metrics, else the app itself (the key it always had). */
    private function latchScope(string $metric): string
    {
        return $this->server->server_id !== null && in_array($metric, self::HOST_METRICS, true)
            ? "server:{$this->server->server_id}"
            : (string) $this->server->id;
    }

    private function resolveThresholds(): array
    {
        if (! empty($this->server->resource_alert_thresholds)) {
            return $this->server->resource_alert_thresholds;
        }

        $global = Config::getValue('resource_alert_thresholds');

        return ! empty($global) ? $global : self::DEFAULT_THRESHOLDS;
    }

    private function sendTelegram(TelegramService $telegram, AlertChannelResolver $channels, array $crossings): void
    {
        $lines = array_map(fn ($c) => '• '.$telegram->escapeMarkdownV2($c['label']).': '.
            $telegram->escapeMarkdownV2((string) round($c['value'], 2)).'% '.
            '\\(threshold: '.$telegram->escapeMarkdownV2((string) $c['threshold']).'%\\)',
            $crossings
        );

        $message = ">──────────────────────\n>⚠️ *Resource Usage Alert*\n>──────────────────────\n\n".
            $this->subjectLines($telegram).
            "*Threshold Crossings:*\n".implode("\n", $lines)."\n".
            '*Reported At*: '.$telegram->escapeMarkdownV2(TimezoneService::formatForTelegram(now()));

        $configName = $channels->nameFor($this->server, TelegramAlertType::Resources);
        $result = $telegram->sendMessageByConfig($configName, app(AlertPolicy::class)->tagged($this->server, $message, $telegram), silent: app(AlertPolicy::class)->silent($this->server));

        if (! $result['success']) {
            Log::error('SendResourceThresholdAlertJob: Telegram send failed', [
                'server_id' => $this->server->id,
                'error' => $result['error'] ?? 'Unknown error',
            ]);
        }
    }

    /** The app, and the server it runs on when one is assigned: CPU and RAM are that server's. */
    private function subjectLines(TelegramService $telegram): string
    {
        $host = $this->server->server;

        if ($host === null) {
            return '*Server*: '.$telegram->escapeMarkdownV2($this->server->name)."\n";
        }

        return '*Server*: '.$telegram->escapeMarkdownV2($host->name)."\n".
            '*Reported by*: '.$telegram->escapeMarkdownV2($this->server->name)."\n";
    }

    private function sendEmail(AlertContactService $contacts, array $crossings): void
    {
        $recipients = $contacts->getRecipientsForSystem($this->server)->all();

        if (empty($recipients)) {
            return;
        }

        try {
            Mail::to($recipients)->send(new ResourceThresholdAlert([
                ['server' => $this->server, 'crossings' => $crossings],
            ]));
        } catch (\Exception $e) {
            Log::error('SendResourceThresholdAlertJob: email send failed', [
                'server_id' => $this->server->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
