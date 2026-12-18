<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Jobs\SendCronJobAlertJob;
use App\Jobs\SendCronJobSuccessJob;
use App\Jobs\SendResourceThresholdAlertJob;
use App\Jobs\SendServerCronJobAlertJob;
use App\Jobs\SendSiteUpAlertJob;
use App\Jobs\SendWorkloadAlertJob;
use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemBeaconError;
use App\Services\AlertContactService;
use App\Services\MonitoredSystemServices\AgentSnapshotService;
use App\Services\MonitoredSystemServices\CronJobSyncService;
use App\Services\MonitoredSystemServices\NpmPackageSyncService;
use App\Services\MonitoredSystemServices\PackageSyncService;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class BeaconController extends Controller
{
    /** Laravel re-runs the transaction on deadlock / lock-wait errors up to this many times. */
    private const TRANSACTION_ATTEMPTS = 3;

    /** Longer than any Composer version string BeaconX reports. */
    private const AGENT_VERSION_MAX_LENGTH = 50;

    /** Bounds for the host size BeaconX 9.2+ reports; anything outside is dropped. */
    private const MAX_CPU_CORES = 4096;

    private const MAX_RAM_TOTAL_MB = 1073741824; // 1 PiB

    private const MAX_DISK_TOTAL_GB = 1048576; // 1 PiB

    /** More pending OS updates than any host has; a larger count is dropped. */
    private const MAX_PENDING_UPDATES = 100000;

    /** An APP_ENV value: a short name of letters, digits, dots, dashes and underscores. */
    private const ENVIRONMENT_PATTERN = '/^[A-Za-z0-9._-]{1,50}$/';

    public function __construct(
        private readonly AgentSnapshotService $agentSnapshots,
        private readonly CronJobSyncService $cronJobs,
        private readonly PackageSyncService $packages,
        private readonly NpmPackageSyncService $npmPackages,
    ) {}

    /**
     * Store beacon health data from external monitoring systems.
     *
     * This endpoint receives health metrics from BeaconX monitoring agents.
     * The request must include a valid X-Beacon-Token header that matches
     * an enabled monitored system's API token.
     *
     * @param  Request  $request  The incoming HTTP request
     *
     * @api {post} /v1/report Beacon Health Report
     *
     * @apiName StoreBeaconData
     *
     * @apiGroup Beacon
     *
     * @apiVersion 1.0.0
     *
     * @apiHeader {String} X-Beacon-Token API token for authentication
     *
     * @apiHeaderExample {json} Header-Example:
     *     {
     *       "X-Beacon-Token": "your-api-token-here"
     *     }
     *
     * @apiParam {Object} system System metrics
     * @apiParam {Number{0-100}} system.ram RAM usage percentage (required)
     * @apiParam {Number{0-100}} system.disk Disk usage percentage (required)
     * @apiParam {Number{0-100}} [system.cpu] CPU usage percentage (optional, defaults to 0)
     * @apiParam {Object} workload Workload metrics
     * @apiParam {Number{0..}} [workload.failed_jobs] Number of failed jobs (optional, defaults to 0)
     *
     * @apiParamExample {json} Request-Example:
     *     {
     *       "system": {
     *         "cpu": 45.5,
     *         "ram": 67.8,
     *         "disk": 23.4
     *       },
     *       "workload": {
     *         "failed_jobs": 2
     *       }
     *     }
     *
     * @apiSuccess {String} status Response status message
     *
     * @apiSuccessExample {json} Success-Response:
     *     HTTP/1.1 200 OK
     *     {
     *       "status": "signal_received"
     *     }
     *
     * @apiError {String} message Error message
     * @apiError {Object} errors Validation errors (422 only)
     *
     * @apiErrorExample {json} Validation-Error:
     *     HTTP/1.1 422 Unprocessable Entity
     *     {
     *       "message": "Invalid data format",
     *       "errors": {
     *         "system.ram": ["The system.ram field is required."]
     *       }
     *     }
     * @apiErrorExample {json} Authentication-Error:
     *     HTTP/1.1 401 Unauthorized
     *     {
     *       "message": "Beacon not recognized"
     *     }
     * @apiErrorExample {json} Server-Error:
     *     HTTP/1.1 500 Internal Server Error
     *     {
     *       "message": "Failed to process beacon data",
     *       "error": "Internal server error"
     *     }
     */
    public function store(Request $request): JsonResponse
    {
        $server = $request->attributes->get('beacon_server');

        if (! $server) {
            return response()->json(['message' => 'Beacon server not found'], 404);
        }

        if (! $server->is_active) {
            Log::info('Beacon signal ignored — system is inactive', [
                'server_id' => $server->id,
                'server_name' => $server->name,
            ]);

            return response()->json(['status' => 'signal_received']);
        }

        // Validate the incoming data
        try {
            $request->validate([
                'system.ram' => 'required|numeric|min:0|max:100',
                'system.disk' => 'required|numeric|min:0|max:100',
                'system.cpu' => 'nullable|numeric|min:0|max:100',
                'system.uptime' => 'nullable|integer|min:0',
                'system.network' => 'nullable|array',
                'system.network.rx' => 'nullable|integer|min:0',
                'system.network.tx' => 'nullable|integer|min:0',
                'system.disk_io' => 'nullable|array',
                'system.disk_io.reads' => 'nullable|numeric|min:0',
                'system.disk_io.writes' => 'nullable|numeric|min:0',
                'workload.failed_jobs' => 'nullable|integer|min:0',
                'workload.pending_jobs' => 'nullable|integer|min:0',
                'workload.processed_today' => 'nullable|integer|min:0',
                'logs' => 'nullable|array',
                'sessions' => 'nullable|array',
                'database' => 'nullable|array',
                'database.driver' => 'nullable|string|in:mysql,mariadb,pgsql,sqlsrv',
                'cache' => 'nullable|array',
                'performance.avg_response_time' => 'nullable|numeric|min:0',
                'security' => 'nullable|array',
                'runtime' => 'nullable|array',
            ]);
        } catch (ValidationException $e) {
            MonitoredSystemBeaconError::create([
                'monitored_system_id' => $server->id,
                'type' => 'validation_failure',
                'message' => $e->getMessage(),
                'payload' => $request->all(),
                'occurred_at' => now(),
                // Events are instantaneous; only silences stay open until resolved.
                'resolved_at' => now(),
            ]);

            return response()->json([
                'message' => 'Invalid data format',
                'errors' => $e->errors(),
            ], 422);
        }

        $data = $request->all();

        $cpuUsage = (float) ($data['system']['cpu'] ?? 0);
        $ramUsage = (float) $data['system']['ram'];
        $diskUsage = (float) $data['system']['disk'];

        try {
            $checkedAt = now();

            $closedSilence = null;
            $cronJobs = collect();

            DB::transaction(function () use (&$server, &$closedSilence, &$cronJobs, $cpuUsage, $ramUsage, $diskUsage, $data, $checkedAt) {
                // Take the row's exclusive lock before inserting the health log. The insert's
                // FK check takes a shared lock on this row, so two concurrent beacons that both
                // insert first and then try to update would deadlock; locking first serialises them.
                $server = MonitoredSystem::whereKey($server->id)->lockForUpdate()->firstOrFail();

                // Slow-changing agent facts live once in a snapshot; the health log keeps
                // the per-beacon metrics. HealthLog::fullMetaData() rebuilds the payload.
                [$metaData, $snapshot] = $this->agentSnapshots->store($server, [
                    'failed_jobs' => $data['workload']['failed_jobs'] ?? 0,
                    'pending_jobs' => $data['workload']['pending_jobs'] ?? 0,
                    'processed_jobs_today' => $data['workload']['processed_today'] ?? 0,
                    'uptime' => $data['system']['uptime'] ?? null,
                    'network' => $data['system']['network'] ?? null,
                    'disk_io' => $data['system']['disk_io'] ?? null,
                    'logs' => $data['logs'] ?? [],
                    'sessions' => $data['sessions']['active'] ?? null,
                    'database' => $data['database'] ?? [],
                    'cache' => $data['cache'] ?? [],
                    'avg_response_time' => $data['performance']['avg_response_time'] ?? null,
                    'security' => $data['security'] ?? [],
                    'runtime' => $data['runtime'] ?? [],
                    // Under meta in the report, but a fact of the agent like runtime.
                    'beaconx_version' => $this->reportedAgentVersion($data['meta']['beaconx_version'] ?? null),
                    // APP_ENV, under meta too; tells whether debug mode is on in production.
                    'environment' => $this->reportedEnvironment($data['meta']['environment'] ?? null),
                    // The host's size, under system in the report but a fact like runtime.
                    'host' => $this->reportedHost($data['system'] ?? []),
                    // Pending OS updates and reboot (BeaconX 9.3+), a fact of the host like its size.
                    'os_updates' => $this->reportedOsUpdates($data['system']['updates'] ?? null),
                    'timestamp' => now()->toISOString(),
                ], $checkedAt);

                $server->healthLogs()->create([
                    'cpu_usage' => $cpuUsage,
                    'ram_usage' => $ramUsage,
                    'disk_usage' => $diskUsage,
                    'status' => 'healthy',
                    'meta_data' => $metaData,
                    'agent_snapshot_id' => $snapshot->id,
                ]);

                // Only the beacon signal changes here: consecutive_failures belongs to HTTP
                // probes, and status / is_online are derived, so an HTTP outage stays Down.
                $update = [
                    'beacon_online' => true,
                    'last_checked_at' => $checkedAt,
                    'last_beacon_at' => $checkedAt,
                ];

                // Where the agent runs, for suggesting its server. Not validated with the
                // report: an odd value is dropped rather than failing the beacon.
                $hostname = $this->reportedHostname($data['meta']['hostname'] ?? null);
                if ($hostname !== null) {
                    $update['reported_hostname'] = $hostname;
                }

                // response_times holds HTTP probe latency only; the agent's in-app average
                // is a different measure and is kept on the health log (avg_response_time).
                $server->fill($update);

                $server->recomputeOverallStatus();
                $server->save();

                // Any beacon ends a silence, even if the system was never marked offline
                // (unconfirmed miss, or a maintenance window suppressing status flips).
                // Left open, it would count as downtime until now forever.
                $closedSilence = MonitoredSystemBeaconError::where('monitored_system_id', $server->id)
                    ->where('type', 'silence')
                    ->whereNull('resolved_at')
                    ->latest('occurred_at')
                    ->first();
                $closedSilence?->update(['resolved_at' => $checkedAt]);

                // Not validated with the report: a malformed cron section loses only its
                // own entries, never the beacon.
                $cronJobs = $this->cronJobs->sync($server, $data['cron'] ?? null, $checkedAt);

                // Likewise not validated: the package list comes only when composer.lock changed
                // or once a day, and a malformed one loses only its own entries.
                $this->packages->sync($server, $data['composer'] ?? null, $checkedAt);
                $this->npmPackages->sync($server, $data['npm'] ?? null, $checkedAt);
            }, self::TRANSACTION_ATTEMPTS);

            // Outside the transaction: it can scan 30 days of status logs and must not
            // hold the row lock that serialises concurrent beacons.
            $server->updateUptimeCache();

            // Only a confirmed silence was alerted as down, so only its end earns a
            // recovery alert; a late beacon that never confirmed stays quiet.
            $recovered = $closedSilence?->isConfirmedSilence() ?? false;

            if ($recovered && $server->shouldSendBeaconAlerts()) {
                Log::info('Beacon recovery detected — dispatching up alert', [
                    'server_id' => $server->id,
                    'server_name' => $server->name,
                    'missed_checks' => $closedSilence->consecutive_failures,
                ]);
                $recipients = app(AlertContactService::class)->getRecipientsForSystem($server)->all();
                SendSiteUpAlertJob::dispatch($server, 0, 200, $recipients);
            }

            // Queue resource-threshold checks so slow Telegram calls cannot block the beacon response.
            SendResourceThresholdAlertJob::dispatch($server, [
                'cpu' => $cpuUsage,
                'ram' => $ramUsage,
                'disk' => $diskUsage,
            ]);

            // Queue and database trouble, queued like the thresholds; only the figures it
            // reads, so the job never carries the database's error text or the rest.
            SendWorkloadAlertJob::dispatch($server, [
                'database' => [
                    'status' => $data['database']['status'] ?? null,
                    'connections_used_pct' => $data['database']['connections_used_pct'] ?? null,
                ],
                'pending_jobs' => $data['workload']['pending_jobs'] ?? null,
                'failed_jobs' => $data['workload']['failed_jobs'] ?? null,
            ]);

            if ($cronJobs->isNotEmpty()) {
                // On an assigned server, one alert for all its apps once their beacons are in.
                if ($server->server_id !== null) {
                    SendServerCronJobAlertJob::dispatch($server->server_id)
                        ->delay(now()->addSeconds(SendServerCronJobAlertJob::GATHER_SECONDS));
                } else {
                    SendCronJobAlertJob::dispatch($server, $cronJobs->pluck('id')->all());
                }

                // A quiet note for the jobs that asked to have their successes announced.
                if ($cronJobs->contains(fn ($job) => (bool) $job->notify_on_success)) {
                    SendCronJobSuccessJob::dispatch($server, $cronJobs->pluck('id')->all());
                }
            }

            Log::info('Beacon signal received', [
                'server_id' => $server->id,
                'server_name' => $server->name,
                'cpu' => $cpuUsage,
                'ram' => $ramUsage,
                'disk' => $diskUsage,
                'recovered' => $recovered,
            ]);

            return response()->json(['status' => 'signal_received']);
        } catch (Exception $e) {
            // Ingestion failure does not necessarily mean the monitored system is down.
            Log::error('Beacon data processing failed', [
                'server_id' => $server->id,
                'error' => $e->getMessage(),
                'data' => $data,
            ]);

            MonitoredSystemBeaconError::create([
                'monitored_system_id' => $server->id,
                'type' => 'ingestion_failure',
                'message' => $e->getMessage(),
                'payload' => $data,
                'occurred_at' => now(),
                // Events are instantaneous; only silences stay open until resolved.
                'resolved_at' => now(),
            ]);

            return response()->json([
                'message' => 'Failed to process beacon data',
                'error' => 'Internal server error',
            ], 500);
        }
    }

    /** A hostname as BeaconX reports it, or null for anything that is not one. */
    private function reportedHostname(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $hostname = strtolower(trim($value));

        return $hostname !== '' && strlen($hostname) <= 255 && preg_match('/^[a-z0-9._-]+$/', $hostname) === 1 ? $hostname : null;
    }

    /**
     * CPU cores, total RAM and disk size as BeaconX 9.2+ reports them, or null
     * when none is usable. Not validated with the report: an odd value is
     * dropped rather than failing the beacon.
     *
     * @param  array<string, mixed>  $system
     * @return array{cpu_cores: ?int, ram_total_mb: ?int, disk_total_gb: ?float}|null
     */
    private function reportedHost(array $system): ?array
    {
        $whole = fn (mixed $value, int $max) => is_int($value) && $value > 0 && $value <= $max ? $value : null;
        $disk = $system['disk_total_gb'] ?? null;

        $host = [
            'cpu_cores' => $whole($system['cpu_cores'] ?? null, self::MAX_CPU_CORES),
            'ram_total_mb' => $whole($system['ram_total_mb'] ?? null, self::MAX_RAM_TOTAL_MB),
            'disk_total_gb' => (is_int($disk) || is_float($disk)) && $disk > 0 && $disk <= self::MAX_DISK_TOTAL_GB ? round((float) $disk, 1) : null,
        ];

        return array_filter($host, fn ($value) => $value !== null) === [] ? null : $host;
    }

    /**
     * Pending OS updates and reboot as BeaconX 9.3+ reports them, or null when
     * none is usable. Not validated with the report: an odd value is dropped
     * rather than failing the beacon.
     *
     * @return array{reboot_required: ?bool, pending: ?int, security: ?int, checked_at: ?string}|null
     */
    private function reportedOsUpdates(mixed $updates): ?array
    {
        if (! is_array($updates)) {
            return null;
        }

        $count = fn (mixed $value) => is_int($value) && $value >= 0 && $value <= self::MAX_PENDING_UPDATES ? $value : null;
        $checkedAt = $updates['checked_at'] ?? null;

        $osUpdates = [
            'reboot_required' => is_bool($updates['reboot_required'] ?? null) ? $updates['reboot_required'] : null,
            'pending' => $count($updates['pending'] ?? null),
            'security' => $count($updates['security'] ?? null),
            // BeaconX sends UTC as 2026-12-11T06:00:00Z
            'checked_at' => is_string($checkedAt) && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $checkedAt) === 1 ? $checkedAt : null,
        ];

        return array_filter($osUpdates, fn ($value) => $value !== null) === [] ? null : $osUpdates;
    }

    /**
     * The app's APP_ENV ("production", "staging"), or null for anything that
     * does not look like one. Not validated with the report: an odd value is
     * dropped rather than failing the beacon.
     */
    private function reportedEnvironment(mixed $value): ?string
    {
        return is_string($value) && preg_match(self::ENVIRONMENT_PATTERN, $value) === 1 ? $value : null;
    }

    /**
     * The agent's package version as Composer reports it ("v9.1.0", "dev-main"),
     * or null for anything else. Not validated with the report: an odd value is
     * dropped rather than failing the beacon.
     */
    private function reportedAgentVersion(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $version = trim($value);

        return $version !== ''
            && strlen($version) <= self::AGENT_VERSION_MAX_LENGTH
            && preg_match('/^[A-Za-z0-9._+-]+$/', $version) === 1 ? $version : null;
    }
}
