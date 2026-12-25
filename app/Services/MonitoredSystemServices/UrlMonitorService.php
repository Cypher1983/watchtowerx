<?php

declare(strict_types=1);

namespace App\Services\MonitoredSystemServices;

use App\Enums\TelegramAlertType;
use App\Jobs\SendBeaconSilentAlertJob;
use App\Jobs\SendServerBeaconSilentAlertJob;
use App\Jobs\SendServerDownAlertJob;
use App\Jobs\SendServerUpAlertJob;
use App\Jobs\SendSiteDownAlertJob;
use App\Jobs\SendSiteUpAlertJob;
use App\Models\Error;
use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemBeaconError;
use App\Models\MonitoredSystemStatusLog;
use App\Services\AlertContactService;
use App\Services\Resolv\ResolvOutageService;
use App\Services\SystemServices\PublicAddressGuard;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class UrlMonitorService
{
    private const REMINDER_INTERVAL_MINUTES = 30;

    /** First attempts of a monitoring run are sent concurrently, at most this many at a time. */
    private const PROBE_CONCURRENCY = 10;

    protected int $timeoutSeconds = 15;

    // 1xx–3xx: server is responding. 400/401/403/405/406/410/429: server is up, content-level issue only.
    // Redirect codes (301/302/307/308) are included for documentation; Laravel follows redirects by default.
    protected array $validStatusCodes = [
        200, 201, 202, 203, 204, 205, 206,
        301, 302, 303, 304, 307, 308,
        400, 401, 403, 405, 406, 410, 429,
    ];

    protected int $failureThreshold = 2;

    /**
     * Down alerts held back during monitorAllSites(); null outside a full run.
     *
     * @var list<array{site: MonitoredSystem, isReminder: bool, recipients: array<int, string>}>|null
     */
    protected ?array $deferredDownAlerts = null;

    /**
     * Recovery alerts held back during monitorAllSites(); null outside a full run.
     *
     * @var list<array{site: MonitoredSystem, responseTime: float, statusCode: int, recipients: array<int, string>}>|null
     */
    protected ?array $deferredUpAlerts = null;

    /**
     * Beacon silence alerts held back during handleHeartbeatsSilent(); null outside it.
     *
     * @var list<array{system: MonitoredSystem, isReminder: bool, recipients: array<int, string>, misses: int}>|null
     */
    protected ?array $deferredSilenceAlerts = null;

    protected int $maxAttempts = 3;

    protected array $retryDelaySeconds = [1, 2];

    public function __construct(
        protected readonly AlertContactService $contactService,
        protected readonly UptimeCalculatorService $uptimeCalculator,
        protected readonly PublicAddressGuard $addressGuard,
        protected readonly AlertChannelResolver $channels,
        protected readonly ResolvOutageService $resolvOutages,
    ) {
        // Load timeout from DB-backed app config with safe fallback.
        try {
            $configuredTimeout = (int) app_config('url_monitor_timeout_seconds', 15);
        } catch (\Throwable $e) {
            $configuredTimeout = 15;
        }

        $this->timeoutSeconds = max(1, $configuredTimeout);
    }

    /**
     * Probe every active site with HTTP checks enabled. http_checks_enabled is the
     * only switch: a BeaconX system with HTTP checks on is probed as well, so its
     * combined status covers both signals. (enable_cron_monitoring is no longer read.)
     */
    public function monitorAllSites(): array
    {
        $sites = MonitoredSystem::where('is_active', 1)
            ->where('type', 'Website')
            ->where('http_checks_enabled', true)
            ->get();

        // One slow or dead site must not delay the rest: the first attempt for every
        // site goes out concurrently; retries and state changes stay per site.
        $firstAttempts = $this->fetchFirstAttempts($sites);

        // Down and recovery alerts are collected during the run and sent at the end,
        // so sites on one server that change state together produce one message.
        $this->deferredDownAlerts = [];
        $this->deferredUpAlerts = [];

        try {
            return $sites
                ->map(fn (MonitoredSystem $site) => $this->monitorSite($site, $firstAttempts[$site->id] ?? null))
                ->all();
        } finally {
            $this->dispatchDeferredDownAlerts();
            $this->dispatchDeferredUpAlerts();
            $this->deferredDownAlerts = null;
            $this->deferredUpAlerts = null;
        }
    }

    /**
     * Sends the down alerts collected during a run: one combined alert per server
     * (assigned server, else the address the URL resolves to) and Telegram channel,
     * or the usual single-site alert when a server has only one site down.
     */
    protected function dispatchDeferredDownAlerts(): void
    {
        collect($this->deferredDownAlerts ?? [])
            ->groupBy(fn (array $alert) => implode('|', [
                $this->serverKey($alert['site']),
                // One environment per message: its policy decides the channels.
                $alert['site']->env_type ?? '',
                $this->channels->nameFor($alert['site'], TelegramAlertType::Outages) ?? '',
                $alert['isReminder'] ? 'reminder' : 'first',
            ]))
            ->each(function (Collection $alerts) {
                $first = $alerts->first();

                if ($alerts->count() === 1) {
                    SendSiteDownAlertJob::dispatch($first['site'], $first['isReminder'], $first['recipients']);

                    return;
                }

                /** @var EloquentCollection<int, MonitoredSystem> $sites */
                $sites = new EloquentCollection($alerts->pluck('site')->values()->all());

                SendServerDownAlertJob::dispatch(
                    $sites,
                    $first['isReminder'],
                    $alerts->mapWithKeys(fn (array $alert) => [$alert['site']->id => $alert['recipients']])->all(),
                    $this->serverLabel($first['site']),
                );
            });
    }

    /**
     * Sends the recovery alerts collected during a run, grouped like the down alerts.
     */
    protected function dispatchDeferredUpAlerts(): void
    {
        collect($this->deferredUpAlerts ?? [])
            ->groupBy(fn (array $alert) => implode('|', [
                $this->serverKey($alert['site']),
                // One environment per message: its policy decides the channels.
                $alert['site']->env_type ?? '',
                $this->channels->nameFor($alert['site'], TelegramAlertType::Outages) ?? '',
            ]))
            ->each(function (Collection $alerts) {
                $first = $alerts->first();

                if ($alerts->count() === 1) {
                    SendSiteUpAlertJob::dispatch($first['site'], $first['responseTime'], $first['statusCode'], $first['recipients']);

                    return;
                }

                /** @var EloquentCollection<int, MonitoredSystem> $sites */
                $sites = new EloquentCollection($alerts->pluck('site')->values()->all());

                SendServerUpAlertJob::dispatch(
                    $sites,
                    $alerts->mapWithKeys(fn (array $alert) => [$alert['site']->id => [
                        'response_time' => $alert['responseTime'],
                        'status_code' => $alert['statusCode'],
                    ]])->all(),
                    $alerts->mapWithKeys(fn (array $alert) => [$alert['site']->id => $alert['recipients']])->all(),
                    $this->serverLabel($first['site']),
                );
            });
    }

    /** Which server a site is on: its assigned server, else its resolved address, else itself. */
    protected function serverKey(MonitoredSystem $site): string
    {
        return match (true) {
            $site->server_id !== null => "server:{$site->server_id}",
            $site->resolved_ip !== null => "ip:{$site->resolved_ip}",
            default => "site:{$site->id}",
        };
    }

    protected function serverLabel(MonitoredSystem $site): string
    {
        return $site->server?->name ?? "server {$site->resolved_ip}";
    }

    /**
     * Sends the first attempt for every site that passes the public-address check
     * (made here, right before fetching).
     *
     * @param  Collection<int, MonitoredSystem>  $sites
     * @return array<int, array{outcome: Response|\Throwable, response_time: float}>
     */
    protected function fetchFirstAttempts(Collection $sites): array
    {
        $probed = $sites->filter(fn (MonitoredSystem $site) => $this->addressGuard->isPublicUrl($site->url));

        if ($probed->isEmpty()) {
            return [];
        }

        $start = microtime(true);
        $outcomes = Http::pool(fn (Pool $pool) => $probed->map(fn (MonitoredSystem $site) => $pool->as((string) $site->id)
            ->timeout($this->timeoutSeconds)
            ->when(! ($site->verify_ssl ?? true), fn ($http) => $http->withoutVerifying())
            ->get($site->url))->all(), self::PROBE_CONCURRENCY);
        $elapsedMs = (microtime(true) - $start) * 1000;

        $attempts = [];
        foreach ($outcomes as $siteId => $outcome) {
            $totalTime = $outcome instanceof Response ? ($outcome->handlerStats()['total_time'] ?? null) : null;
            $attempts[(int) $siteId] = [
                'outcome' => $outcome,
                'response_time' => $totalTime !== null ? $totalTime * 1000 : $elapsedMs,
            ];
        }

        return $attempts;
    }

    /**
     * Monitor a specific site. $firstAttempt is a first attempt already fetched by
     * monitorAllSites(); without it the site is fetched here.
     *
     * @param  array{outcome: Response|\Throwable, response_time: float}|null  $firstAttempt
     */
    public function monitorSite(MonitoredSystem $site, ?array $firstAttempt = null): array
    {
        try {
            Log::info("Checking system: {$site->name} ({$site->url})");
            $responseTime = null;
            $statusCode = null;
            $newStatus = 'Up';
            $error = null;
            $errorType = null;
            $errorMessage = null;
            $currentFailures = $site->consecutive_failures ?? 0;

            if ($site->type === 'Website') {
                $checkResult = $this->checkWebsiteWithRetry($site, $firstAttempt);
                $responseTime = $checkResult['response_time'];
                $statusCode = $checkResult['status_code'];
                $newStatus = $checkResult['status'];
                $error = $checkResult['error'];
                $errorType = $checkResult['error_type'];
                $errorMessage = $checkResult['error_message'];

                // Debounce first transient failures to reduce false positives.
                if ($newStatus === 'Down' && $site->http_online !== false && ($currentFailures + 1) < $this->failureThreshold) {
                    $site->consecutive_failures = $currentFailures + 1;
                    $site->last_checked_at = now();
                    $site->last_error = $error ?? 'Transient check failure';
                    $site->save();

                    Log::warning("Transient failure for {$site->name}; keeping site online until {$this->failureThreshold} consecutive failures.", [
                        'site_id' => $site->id,
                        'error' => $error,
                        'consecutive_failures' => $site->consecutive_failures,
                    ]);

                    return [
                        'site' => $site->name,
                        'url' => $site->url,
                        'type' => $site->type,
                        'status' => 'Up',
                        'response_time' => $responseTime ? round($responseTime, 2) : null,
                        'status_code' => $statusCode,
                        'uptime_30d' => $site->uptime_30d,
                        'last_error' => $site->last_error,
                        'warning' => 'Transient failure detected; waiting for confirmation before marking offline.',
                    ];
                }

                // Log this check in monitored_system_status_logs only for stable states.
                MonitoredSystemStatusLog::create([
                    'monitored_system_id' => $site->id,
                    'status' => $newStatus,
                    'checked_at' => now(),
                    'response_time' => $responseTime ? round($responseTime, 2) : null,
                    'status_code' => $statusCode,
                    'source' => 'http',
                ]);

                // Suppress the status flip in the DB when inside a maintenance window.
                $suppressFlip = $newStatus === 'Down'
                    && $site->isInMaintenance()
                    && $site->maintenance_suppress_status_flips;

                if (! $suppressFlip) {
                    $site->last_error = $error;
                }

                // Calculate uptime_30d
                $this->calculateAndUpdateUptime($site);

                // Save all changes including uptime calculation
                $site->save();
            }

            if ($newStatus === 'Up') {
                $this->handleSiteOnline($site, $responseTime ?? 0, $statusCode ?? 200);

                return [
                    'site' => $site->name,
                    'url' => $site->url,
                    'type' => $site->type,
                    'status' => 'Up',
                    'response_time' => $responseTime ? round($responseTime, 2) : null,
                    'status_code' => $statusCode,
                    'uptime_30d' => $site->uptime_30d,
                    'last_error' => $site->last_error,
                ];
            } else {
                $this->handleSiteOffline($site, $error ?? 'Unknown error');

                return [
                    'site' => $site->name,
                    'url' => $site->url,
                    'type' => $site->type,
                    'status' => 'Down',
                    'error' => $error ?? 'Unknown error',
                    'consecutive_failures' => $site->consecutive_failures,
                    'uptime_30d' => $site->uptime_30d,
                    'last_error' => $site->last_error,
                ];
            }
        } catch (\Exception $e) {
            try {
                MonitoredSystemStatusLog::create([
                    'monitored_system_id' => $site->id,
                    'status' => 'Down',
                    'checked_at' => now(),
                    'response_time' => null,
                    'status_code' => null,
                    'source' => 'http',
                ]);
            } catch (\Throwable) {
            }
            $site->last_error = $e->getMessage();
            $this->calculateAndUpdateUptime($site);
            $site->save();
            $this->handleSiteOffline($site, $e->getMessage());

            return [
                'site' => $site->name,
                'url' => $site->url,
                'type' => $site->type,
                'status' => 'Down',
                'error' => $e->getMessage(),
                'consecutive_failures' => $site->consecutive_failures,
                'uptime_30d' => $site->uptime_30d,
                'last_error' => $site->last_error,
            ];
        }
    }

    /**
     * Execute a website check with internal retries and exponential backoff.
     */
    protected function checkWebsiteWithRetry(MonitoredSystem $site, ?array $firstAttempt = null): array
    {
        $lastFailure = [
            'status' => 'Down',
            'response_time' => null,
            'status_code' => null,
            'error' => 'Unknown error',
            'error_type' => 'UnknownError',
            'error_message' => 'Unknown error',
        ];

        // Re-check right before fetching: DNS may have changed since the URL was validated.
        $addresses = $this->addressGuard->publicAddressesOfUrl($site->url);

        if ($addresses !== []) {
            // Sites without an assigned server are grouped by this for combined alerts.
            $site->resolved_ip = $addresses[0];
        }

        if ($addresses === []) {
            $lastFailure['error'] = 'Blocked: URL does not resolve to a public address';
            $lastFailure['error_type'] = 'BlockedAddress';
            $lastFailure['error_message'] = $lastFailure['error'];

            Log::warning("Probe blocked for {$site->name}: URL does not resolve to a public address", [
                'site_id' => $site->id,
            ]);

            Error::create([
                'system_id' => $site->id,
                'error_code' => 'blocked',
                'error_type' => $lastFailure['error_type'],
                'error_message' => $lastFailure['error_message'],
                'occurred_at' => now(),
            ]);

            return $lastFailure;
        }

        for ($attempt = 1; $attempt <= $this->maxAttempts; $attempt++) {
            $attemptStart = microtime(true);

            try {
                if ($attempt === 1 && $firstAttempt !== null) {
                    // Fetched concurrently by monitorAllSites(); handled exactly like a live attempt.
                    $responseTime = $firstAttempt['response_time'];
                    $response = $firstAttempt['outcome'];

                    if ($response instanceof \Throwable) {
                        throw $response instanceof ConnectionException
                            ? $response
                            : new ConnectionException($response->getMessage(), 0, $response);
                    }
                } else {
                    $response = Http::timeout($this->timeoutSeconds)
                        ->when(! ($site->verify_ssl ?? true), fn ($h) => $h->withoutVerifying())
                        ->get($site->url);
                    $responseTime = (microtime(true) - $attemptStart) * 1000;
                }
                $statusCode = $response->status();

                if (in_array($statusCode, $this->validStatusCodes, true)) {
                    return [
                        'status' => 'Up',
                        'response_time' => $responseTime,
                        'status_code' => $statusCode,
                        'error' => null,
                        'error_type' => null,
                        'error_message' => null,
                    ];
                }

                $lastFailure = $this->buildHttpFailureResult($statusCode, $responseTime);

                // Retry transient server-side failures only.
                $shouldRetry = $statusCode >= 500;
                if ($shouldRetry && $attempt < $this->maxAttempts) {
                    $this->sleepBeforeRetry($attempt);

                    continue;
                }

                break;
            } catch (ConnectionException $e) {
                $responseTime = $attempt === 1 && $firstAttempt !== null
                    ? $firstAttempt['response_time']
                    : (microtime(true) - $attemptStart) * 1000;
                $lastFailure = $this->buildConnectionFailureResult($e->getMessage(), $responseTime);

                if ($attempt < $this->maxAttempts) {
                    $this->sleepBeforeRetry($attempt);

                    continue;
                }
            }
        }

        Error::create([
            'system_id' => $site->id,
            'error_code' => $this->formatErrorCodeForStorage($lastFailure['status_code'], $lastFailure['error_type']),
            'error_type' => $lastFailure['error_type'],
            'error_message' => $lastFailure['error_message'],
            'occurred_at' => now(),
        ]);

        return $lastFailure;
    }

    protected function buildHttpFailureResult(int $statusCode, float $responseTime): array
    {
        if ($statusCode >= 500) {
            $errorType = 'ServerError';
            $errorMessage = "Server Error (HTTP {$statusCode})";
            $error = $errorMessage;
        } elseif ($statusCode >= 400) {
            $errorType = 'ClientError';
            $errorMessage = "Client Error (HTTP {$statusCode})";
            $error = $errorMessage;
        } else {
            $errorType = 'HttpError';
            $errorMessage = "Unexpected HTTP status code: {$statusCode}";
            $error = "HTTP {$statusCode}";
        }

        return [
            'status' => 'Down',
            'response_time' => $responseTime,
            'status_code' => $statusCode,
            'error' => $error,
            'error_type' => $errorType,
            'error_message' => $errorMessage,
        ];
    }

    protected function buildConnectionFailureResult(string $errorMessage, float $responseTime): array
    {
        if (
            strpos($errorMessage, 'Could not resolve host') !== false ||
            strpos($errorMessage, 'getaddrinfo failed') !== false ||
            strpos($errorMessage, 'Name or service not known') !== false
        ) {
            $statusCode = 6;
            $error = 'Could not resolve host';
            $errorType = 'DnsError';
            $normalizedMessage = 'Could not resolve host';
        } elseif (
            strpos($errorMessage, 'Connection timed out') !== false ||
            strpos($errorMessage, 'timeout') !== false
        ) {
            $statusCode = 28;
            $error = 'Connection timeout';
            $errorType = 'TimeoutError';
            $normalizedMessage = 'Connection timed out';
        } elseif (strpos($errorMessage, 'Connection refused') !== false) {
            $statusCode = 7;
            $error = 'Connection refused';
            $errorType = 'ConnectionRefusedError';
            $normalizedMessage = 'Connection refused by server';
        } else {
            $statusCode = 0;
            $error = 'Connection error: '.$errorMessage;
            $errorType = 'ConnectionError';
            $normalizedMessage = 'Connection error: '.$errorMessage;
        }

        return [
            'status' => 'Down',
            'response_time' => $responseTime,
            'status_code' => $statusCode,
            'error' => $error,
            'error_type' => $errorType,
            'error_message' => $normalizedMessage,
        ];
    }

    protected function formatErrorCodeForStorage(?int $statusCode, ?string $errorType): int|string
    {
        if (in_array($errorType, ['ServerError', 'ClientError', 'HttpError'], true)) {
            return $statusCode ?? 0;
        }

        if ($statusCode === null) {
            return 'cURL error';
        }

        return $statusCode > 0 ? "cURL error {$statusCode}" : 'cURL error';
    }

    protected function sleepBeforeRetry(int $attempt): void
    {
        $delaySeconds = $this->retryDelaySeconds[$attempt - 1] ?? 0;

        if ($delaySeconds > 0) {
            usleep($delaySeconds * 1000000);
        }
    }

    /**
     * Handle when a site is online
     */
    protected function handleSiteOnline(MonitoredSystem $site, float $responseTime, int $statusCode): void
    {
        $wasOffline = $site->http_online === false;

        // Only an outage that was alerted earns a recovery: one that came and
        // went inside a maintenance window was never announced.
        if ($wasOffline && $site->last_alert_sent_at !== null) {
            Log::info("Site back online: {$site->name} ({$site->url})");
            $this->sendUpAlert($site, $responseTime, $statusCode);
            $site->last_alert_sent_at = null; // picked up by markHttpOnline's save below
            $this->recordResolvRecovery($site);
        }

        $site->markHttpOnline($responseTime);

        Log::info("Site online: {$site->name} - {$responseTime}ms - HTTP {$statusCode}");
    }

    /**
     * Handle when a site is offline
     */
    protected function handleSiteOffline(MonitoredSystem $site, string $error): void
    {
        $wasOnline = $site->is_online;

        if (! ($site->isInMaintenance() && $site->maintenance_suppress_status_flips)) {
            $site->markHttpOffline();
        }
        // try {
        //     MonitoredSystemStatusLog::create([
        //         'monitored_system_id' => $site->id,
        //         'status' => 'Down',
        //         'checked_at' => now(),
        //         'response_time' => null,
        //         'status_code' => null,
        //     ]);
        // } catch (\Exception $e) {
        //     Log::error("Failed to write status log for {$site->name}: {$e->getMessage()}");
        // }

        // // Update consecutive failures and first detected down timestamp
        // $site->consecutive_failures = ($site->consecutive_failures ?? 0) + 1;
        // if (empty($site->last_downtime_at)) {
        //     $site->last_downtime_at = now();
        // }

        // // Calculate uptime_30d after adding the new status log
        // $this->calculateAndUpdateUptime($site);

        // $site->save();
        Log::warning("Site offline: {$site->name} ({$site->url}) - {$error}");

        // Send down alert when threshold/reminder rules are met.
        $this->sendDownAlert($site);
    }

    protected function sendDownAlert(MonitoredSystem $site): void
    {
        if ($site->isInMaintenance() && $site->maintenance_suppress_alerts) {
            Log::info("Maintenance window: suppressing down alert for {$site->name}", [
                'ends_at' => $site->maintenance_ends_at,
            ]);

            return;
        }

        $shouldSendAlert = false;
        $isReminder = false;

        // Past the threshold with no alert sent yet: a maintenance window muted the
        // first one and the outage outlasted it, so it goes out now.
        $neverAlerted = $site->consecutive_failures > $this->failureThreshold && $site->last_alert_sent_at === null;

        if ($site->consecutive_failures === $this->failureThreshold || $neverAlerted) {
            $shouldSendAlert = true;
        } elseif ($site->consecutive_failures >= $this->failureThreshold && $site->last_alert_sent_at && $site->last_alert_sent_at->addMinutes(30)->isPast()) {
            $shouldSendAlert = true;
            $isReminder = true;
        }

        if (! $shouldSendAlert) {
            Log::info("Skipping down alert until threshold/reminder window is met for: {$site->name}", [
                'consecutive_failures' => $site->consecutive_failures,
            ]);

            return;
        }

        // Someone acknowledged this outage, so the "still down" reminders stop.
        // The first alert has gone out and the recovery alert is unaffected.
        if ($isReminder && $site->isOutageAcknowledged()) {
            Log::info("Outage acknowledged: skipping down reminder for {$site->name}");

            return;
        }

        // Stamp before dispatch so the cron-loop reminder timing is unaffected by queue latency.
        $site->last_alert_sent_at = now();
        $site->save();

        if (! $isReminder) {
            $this->openResolvTicket($site);
        }

        $recipients = $this->contactService->getRecipientsForSystem($site)->all();

        if ($this->deferredDownAlerts !== null) {
            $this->deferredDownAlerts[] = ['site' => $site, 'isReminder' => $isReminder, 'recipients' => $recipients];

            return;
        }

        SendSiteDownAlertJob::dispatch($site, $isReminder, $recipients);
    }

    /**
     * A Resolv problem must never hold back the Telegram and email alerts.
     */
    protected function openResolvTicket(MonitoredSystem $site): void
    {
        try {
            $this->resolvOutages->outageConfirmed($site);
        } catch (\Throwable $e) {
            Log::error('Failed to queue a Resolv outage ticket', ['site_id' => $site->id, 'error' => $e->getMessage()]);
        }
    }

    protected function recordResolvRecovery(MonitoredSystem $site): void
    {
        try {
            $this->resolvOutages->outageRecovered($site);
        } catch (\Throwable $e) {
            Log::error('Failed to queue a Resolv recovery event', ['site_id' => $site->id, 'error' => $e->getMessage()]);
        }
    }

    protected function sendUpAlert(MonitoredSystem $site, float $responseTime, int $statusCode): void
    {
        $recipients = $this->contactService->getRecipientsForSystem($site)->all();

        if ($this->deferredUpAlerts !== null) {
            $this->deferredUpAlerts[] = ['site' => $site, 'responseTime' => $responseTime, 'statusCode' => $statusCode, 'recipients' => $recipients];

            return;
        }

        SendSiteUpAlertJob::dispatch($site, $responseTime, $statusCode, $recipients);
    }

    /**
     * Record one heartbeat check that found a beacon silent: count the miss on the
     * open silence, mark the system down once the silence is confirmed, and send the
     * first alert / 30-minute reminders. Works on a locked, freshly re-read row so a
     * beacon that arrived after the caller loaded $server is never overwritten.
     */
    public function handleHeartbeatSilent(MonitoredSystem $server): void
    {
        $globalThreshold = (int) app_config('beacon_silence_threshold_minutes', MonitoredSystem::DEFAULT_BEACON_SILENCE_THRESHOLD_MINUTES);

        $alert = DB::transaction(function () use (&$server, $globalThreshold): ?array {
            $server = MonitoredSystem::whereKey($server->id)->lockForUpdate()->first();

            if ($server === null || ! $server->isBeaconSilent($globalThreshold)) {
                return null; // a beacon arrived after the candidates were loaded
            }

            return $this->recordSilentCheck($server);
        });

        if ($alert !== null) {
            $recipients = $this->contactService->getRecipientsForSystem($server)->all();

            if ($this->deferredSilenceAlerts !== null) {
                $this->deferredSilenceAlerts[] = ['system' => $server, 'isReminder' => $alert['isReminder'], 'recipients' => $recipients, 'misses' => $alert['misses']];

                return;
            }

            SendBeaconSilentAlertJob::dispatch($server, $alert['isReminder'], $recipients, $alert['misses']);
        }
    }

    /**
     * handleHeartbeatSilent() for every silent system of one heartbeat check, with
     * the alerts sent at the end: apps on one server that fall silent together
     * produce one Telegram message, as HTTP down alerts do.
     *
     * @param  iterable<MonitoredSystem>  $systems
     */
    public function handleHeartbeatsSilent(iterable $systems): void
    {
        $this->deferredSilenceAlerts = [];

        try {
            foreach ($systems as $system) {
                $this->handleHeartbeatSilent($system);
            }
        } finally {
            $this->dispatchDeferredSilenceAlerts();
            $this->deferredSilenceAlerts = null;
        }
    }

    /**
     * One combined alert per assigned server, environment and Telegram channel, or the usual
     * single-app alert. Only an assigned server groups: unlike a URL, a beacon
     * says nothing about the address it runs on.
     */
    protected function dispatchDeferredSilenceAlerts(): void
    {
        collect($this->deferredSilenceAlerts ?? [])
            ->groupBy(fn (array $alert) => implode('|', [
                $alert['system']->server_id !== null ? "server:{$alert['system']->server_id}" : "system:{$alert['system']->id}",
                $alert['system']->env_type ?? '',
                $this->channels->nameFor($alert['system'], TelegramAlertType::BeaconSilent) ?? '',
                $alert['isReminder'] ? 'reminder' : 'first',
            ]))
            ->each(function (Collection $alerts) {
                $first = $alerts->first();

                if ($alerts->count() === 1) {
                    SendBeaconSilentAlertJob::dispatch($first['system'], $first['isReminder'], $first['recipients'], $first['misses']);

                    return;
                }

                /** @var EloquentCollection<int, MonitoredSystem> $systems */
                $systems = new EloquentCollection($alerts->pluck('system')->values()->all());

                SendServerBeaconSilentAlertJob::dispatch(
                    $systems,
                    $first['isReminder'],
                    $alerts->mapWithKeys(fn (array $alert) => [$alert['system']->id => $alert['recipients']])->all(),
                    $alerts->mapWithKeys(fn (array $alert) => [$alert['system']->id => $alert['misses']])->all(),
                    $this->serverLabel($first['system']),
                );
            });
    }

    /**
     * @return array{isReminder: bool, misses: int}|null alert to send, if any
     */
    private function recordSilentCheck(MonitoredSystem $server): ?array
    {
        // One open silence row per outage. Its consecutive_failures counts the check
        // cycles that found the beacon silent; the system's own counter only moves on
        // the online->offline transition, so it cannot count misses.
        $openSilence = MonitoredSystemBeaconError::where('monitored_system_id', $server->id)
            ->where('type', 'silence')
            ->whereNull('resolved_at')
            ->latest('occurred_at')
            ->first();

        if ($openSilence) {
            $openSilence->increment('consecutive_failures');
        } else {
            $openSilence = MonitoredSystemBeaconError::create([
                'monitored_system_id' => $server->id,
                'type' => 'silence',
                'message' => "No beacon heartbeat received since {$server->last_beacon_at?->toISOString()}",
                'consecutive_failures' => 1,
                'occurred_at' => now(),
            ]);
        }

        $misses = (int) $openSilence->consecutive_failures;

        if (! $openSilence->isConfirmedSilence()) {
            Log::info("Beacon late: {$server->name} — waiting for confirmation before marking down", [
                'last_beacon_at' => $server->last_beacon_at?->toISOString(),
                'missed_checks' => $misses,
            ]);

            return null;
        }

        if ($server->beacon_online !== false && ! ($server->isInMaintenance() && $server->maintenance_suppress_status_flips)) {
            $server->beacon_online = false;
            $server->last_checked_at = now();
            $server->recomputeOverallStatus();
            $this->calculateAndUpdateUptime($server);
            $server->save();
        }

        Log::warning("Beacon silent: {$server->name}", [
            'last_beacon_at' => $server->last_beacon_at?->toISOString(),
            'missed_checks' => $misses,
        ]);

        if (! $server->shouldSendBeaconAlerts()) {
            return null;
        }

        $isReminder = false;

        // Throttled per outage on the silence row, independently of HTTP down alerts.
        if ($openSilence->last_alert_sent_at === null) {
            // First alert for this outage. Keyed on "not yet alerted" rather than an exact
            // miss count, so a skipped check cycle or an outage that predates confirmation
            // counting still alerts once.
        } elseif ($openSilence->last_alert_sent_at->copy()->addMinutes(self::REMINDER_INTERVAL_MINUTES)->isPast()) {
            // Acknowledged outages get no "still silent" reminders (as with HTTP).
            if ($server->isOutageAcknowledged()) {
                return null;
            }

            $isReminder = true;
        } else {
            return null;
        }

        $openSilence->update(['last_alert_sent_at' => now()]);

        return ['isReminder' => $isReminder, 'misses' => $misses];
    }

    /**
     * Handle a beacon server that has recovered after a period of silence.
     * Called by CheckHeartbeats when it detects is_online=false but last_beacon_at
     * is within the silence threshold — meaning BeaconController already wrote the
     * recovery to the DB but the model state was not yet flipped (e.g. a missed cycle).
     */
    public function handleBeaconRecovery(MonitoredSystem $server): void
    {
        // Beacon signal only: HTTP state and its failure counter are untouched.
        $server->beacon_online = true;
        $server->last_checked_at = now();
        $server->recomputeOverallStatus();
        $server->save();

        $closedSilence = MonitoredSystemBeaconError::where('monitored_system_id', $server->id)
            ->where('type', 'silence')
            ->whereNull('resolved_at')
            ->latest('occurred_at')
            ->first();
        $closedSilence?->update(['resolved_at' => now()]);

        $server->updateUptimeCache();

        Log::info("Beacon recovered: {$server->name}", [
            'missed_checks' => $closedSilence?->consecutive_failures,
        ]);

        // Only a confirmed silence was alerted as down, so only its end earns a recovery alert.
        if (! ($closedSilence?->isConfirmedSilence() ?? false) || ! $server->shouldSendBeaconAlerts()) {
            return;
        }

        $recipients = $this->contactService->getRecipientsForSystem($server)->all();
        SendSiteUpAlertJob::dispatch($server, 0, 200, $recipients);
    }

    /**
     * Add a new site to monitor
     */
    /**
     * Add a new system to monitor
     */
    public function addSite(string $name, string $url, string $type = 'Website', ?string $notes = null): MonitoredSystem
    {
        return MonitoredSystem::create([
            'name' => $name,
            'url' => $this->normalizeUrl($url),
            'type' => $type,
            'status' => 'Up',
            'uptime_30d' => null,
            'notes' => $notes,
            'is_active' => true,
        ]);
    }

    /**
     * Calculate and update uptime for a monitored system
     */
    protected function calculateAndUpdateUptime(MonitoredSystem $site): void
    {
        $site->uptime_30d = $this->uptimeCalculator->calculate($site);
    }

    /**
     * Normalize URL format
     */
    protected function normalizeUrl(string $url): string
    {
        if (! preg_match('/^https?:\/\//', $url)) {
            $url = 'https://'.$url;
        }

        return rtrim($url, '/');
    }
}
