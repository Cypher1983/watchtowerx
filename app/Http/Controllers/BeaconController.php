<?php

namespace App\Http\Controllers;

use App\Mail\ResourceThresholdAlert;
use App\Models\Config;
use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemStatusLog;
use App\Services\AlertContactService;
use App\Services\SystemServices\TimezoneService;
use App\Services\TelegramService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Exception;

class BeaconController extends Controller
{
    private const RESOURCE_ALERT_THRESHOLDS = [50, 75, 90];

    /**
     * Store beacon health data from external monitoring systems.
     *
     * This endpoint receives health metrics from BeaconX monitoring agents.
     * The request must include a valid X-Beacon-Token header that matches
     * an enabled monitored system's API token.
     *
     * @param Request $request The incoming HTTP request
     * @return \Illuminate\Http\JsonResponse
     *
     * @api {post} /v1/report Beacon Health Report
     * @apiName StoreBeaconData
     * @apiGroup Beacon
     * @apiVersion 1.0.0
     *
     * @apiHeader {String} X-Beacon-Token API token for authentication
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
     * @apiSuccessExample {json} Success-Response:
     *     HTTP/1.1 200 OK
     *     {
     *       "status": "signal_received"
     *     }
     *
     * @apiError {String} message Error message
     * @apiError {Object} errors Validation errors (422 only)
     * @apiErrorExample {json} Validation-Error:
     *     HTTP/1.1 422 Unprocessable Entity
     *     {
     *       "message": "Invalid data format",
     *       "errors": {
     *         "system.ram": ["The system.ram field is required."]
     *       }
     *     }
     *
     * @apiErrorExample {json} Authentication-Error:
     *     HTTP/1.1 401 Unauthorized
     *     {
     *       "message": "Beacon not recognized"
     *     }
     *
     * @apiErrorExample {json} Server-Error:
     *     HTTP/1.1 500 Internal Server Error
     *     {
     *       "message": "Failed to process beacon data",
     *       "error": "Internal server error"
     *     }
     */
    public function store(Request $request)
    {
        $server = $request->attributes->get('beacon_server');

        if (!$server) {
            return response()->json(['message' => 'Beacon server not found'], 404);
        }

        if (!$server->is_active) {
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
            return response()->json([
                'message' => 'Invalid data format',
                'errors' => $e->errors()
            ], 422);
        }

        $data = $request->all();

        $cpuUsage = (float) ($data['system']['cpu'] ?? 0);
        $ramUsage = (float) $data['system']['ram'];
        $diskUsage = (float) $data['system']['disk'];

        $previousHealthLog = $server->healthLogs()->latest('id')->first();
        $previousMetrics = [
            'cpu' => (float) ($previousHealthLog->cpu_usage ?? 0),
            'ram' => (float) ($previousHealthLog->ram_usage ?? 0),
            'disk' => (float) ($previousHealthLog->disk_usage ?? 0),
        ];

        try {
            $checkedAt = now();

            DB::transaction(function () use ($server, $cpuUsage, $ramUsage, $diskUsage, $data, $checkedAt) {
                $server->healthLogs()->create([
                    'cpu_usage'  => $cpuUsage,
                    'ram_usage'  => $ramUsage,
                    'disk_usage' => $diskUsage,
                    'status'     => 'healthy',
                    'meta_data'  => [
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
                        'timestamp' => now()->toISOString(),
                    ],
                ]);

                $server->update([
                    'status' => 'Up',
                    'is_online' => true,
                    'consecutive_failures' => 0,
                    'last_alert_sent_at' => null,
                    'last_checked_at' => $checkedAt,
                    'last_beacon_at' => $checkedAt,
                ]);

                // Record beacon-confirmed availability without triggering a second network probe.
                MonitoredSystemStatusLog::create([
                    'monitored_system_id' => $server->id,
                    'status' => 'Up',
                    'checked_at' => $checkedAt,
                    'response_time' => isset($data['performance']['avg_response_time'])
                        ? (int) round($data['performance']['avg_response_time'])
                        : null,
                    'status_code' => null,
                ]);

                $server->updateUptimeCache();
            });

            // External HTTP call — must remain outside the transaction so a Telegram
            // failure does not roll back the health log writes above.
            $this->sendResourceThresholdAlerts($server, [
                'cpu' => $cpuUsage,
                'ram' => $ramUsage,
                'disk' => $diskUsage,
            ], $previousMetrics);

            return response()->json(['status' => 'signal_received']);
        } catch (Exception $e) {
            // Ingestion failure does not necessarily mean the monitored system is down.
            Log::error('Beacon data processing failed', [
                'server_id' => $server->id,
                'error' => $e->getMessage(),
                'data' => $data
            ]);

            return response()->json([
                'message' => 'Failed to process beacon data',
                'error' => 'Internal server error'
            ], 500);
        }
    }

    private function sendResourceThresholdAlerts(MonitoredSystem $server, array $currentMetrics, array $previousMetrics): void
    {
        $telegramEnabled = is_feature_enabled('send_monitored_site_notifications');
        $emailEnabled    = is_feature_enabled('send_monitored_site_email');

        if (!$telegramEnabled && !$emailEnabled) {
            return;
        }

        if (!$server->is_active) {
            return;
        }

        $labels = ['cpu' => 'CPU', 'ram' => 'RAM', 'disk' => 'Disk'];
        $allCrossings = [];

        foreach ($labels as $metricKey => $metricLabel) {
            $currentValue  = (float) ($currentMetrics[$metricKey] ?? 0);
            $previousValue = (float) ($previousMetrics[$metricKey] ?? 0);

            foreach ($this->resolveThresholds($server) as $threshold) {
                if ($currentValue > $threshold && $previousValue <= $threshold) {
                    $allCrossings[] = [
                        'label'     => $metricLabel,
                        'value'     => $currentValue,
                        'threshold' => $threshold,
                    ];
                }
            }
        }

        if (empty($allCrossings)) {
            return;
        }

        if ($telegramEnabled) {
            $this->sendCombinedTelegramAlert($server, $allCrossings);
        }

        if ($emailEnabled) {
            $this->sendCombinedEmailAlert($server, $allCrossings);
        }
    }

    private function sendCombinedTelegramAlert(MonitoredSystem $server, array $allCrossings): void
    {
        $telegramService = app(TelegramService::class);
        $metricLines = [];

        foreach ($allCrossings as $crossing) {
            $metricLines[] = "• " .
                $telegramService->escapeMarkdownV2($crossing['label']) . ": " .
                $telegramService->escapeMarkdownV2((string) round($crossing['value'], 2)) . "% " .
                "\\(threshold: " . $telegramService->escapeMarkdownV2((string) $crossing['threshold']) . "%\\)";
        }

        $message = ">──────────────────────\n>⚠️ *Resource Usage Alert*\n>──────────────────────\n\n" .
            "*Server*: " . $telegramService->escapeMarkdownV2($server->name) . "\n" .
            "*Threshold Crossings:*\n" .
            implode("\n", $metricLines) . "\n" .
            "*Reported At*: " . $telegramService->escapeMarkdownV2(TimezoneService::formatForTelegram(now()));

        $telegramConfigName = $server->telegramConfig?->name ?? 'support';
        $result = $telegramService->sendMessageByConfig($telegramConfigName, $message);

        if (!$result['success']) {
            Log::error('Failed to send beacon resource threshold Telegram alert', [
                'server_id' => $server->id,
                'crossings' => $allCrossings,
                'error'     => $result['error'] ?? 'Unknown error',
            ]);
        }
    }

    private function sendCombinedEmailAlert(MonitoredSystem $server, array $allCrossings): void
    {
        $recipients = app(AlertContactService::class)
            ->getRecipientsForSystem($server)
            ->all();

        if (empty($recipients)) {
            return;
        }

        try {
            Mail::to($recipients)->send(new ResourceThresholdAlert([
                ['server' => $server, 'crossings' => $allCrossings],
            ]));
        } catch (Exception $e) {
            Log::error('Failed to send beacon resource threshold email alert', [
                'server_id' => $server->id,
                'crossings' => $allCrossings,
                'error'     => $e->getMessage(),
            ]);
        }
    }

    private function resolveThresholds(MonitoredSystem $server): array
    {
        if (!empty($server->resource_alert_thresholds)) {
            return $server->resource_alert_thresholds;
        }

        $global = Config::getValue('resource_alert_thresholds');

        return !empty($global) ? $global : self::RESOURCE_ALERT_THRESHOLDS;
    }
}
