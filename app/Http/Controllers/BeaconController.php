<?php

namespace App\Http\Controllers;

use App\Models\MonitoredSystemStatusLog;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Exception;

class BeaconController extends Controller
{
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

        // Validate the incoming data
        try {
            $request->validate([
                'system.ram' => 'required|numeric|min:0|max:100',
                'system.disk' => 'required|numeric|min:0|max:100',
                'system.cpu' => 'nullable|numeric|min:0|max:100',
                'workload.failed_jobs' => 'nullable|integer|min:0',
                'workload.pending_jobs' => 'nullable|integer|min:0',
                'workload.processed_today' => 'nullable|integer|min:0',
                'logs' => 'nullable|array',
                'sessions' => 'nullable|array',
                'database' => 'nullable|array',
                'cache' => 'nullable|array',
                'performance.avg_response_time' => 'nullable|numeric|min:0',
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'message' => 'Invalid data format',
                'errors' => $e->errors()
            ], 422);
        }

        $data = $request->all();

        try {
            // 1. Log the stats
            $server->healthLogs()->create([
                'cpu_usage'  => $data['system']['cpu'] ?? 0,
                'ram_usage'  => $data['system']['ram'],
                'disk_usage' => $data['system']['disk'],
                'status'     => 'healthy',
                'meta_data'  => [
                    'failed_jobs' => $data['workload']['failed_jobs'] ?? 0,
                    'pending_jobs' => $data['workload']['pending_jobs'] ?? 0,
                    'processed_jobs_today' => $data['workload']['processed_today'] ?? 0,
                    'logs' => $data['logs'] ?? [],
                    'sessions' => $data['sessions']['active'] ?? [],
                    'database' => $data['database'] ?? [],
                    'cache' => $data['cache'] ?? [],
                    'avg_response_time' => $data['performance']['avg_response_time'] ?? [],
                    'timestamp' => now()->toISOString(),
                ],
            ]);

            // 2. Update status and timestamp
            $checkedAt = now();

            $server->update([
                'status' => 'Up',
                'is_online' => true,
                'consecutive_failures' => 0,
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

            return response()->json(['status' => 'signal_received']);
        } catch (Exception $e) {
            // Ingestion failure does not necessarily mean the monitored system is down.
            \Log::error('Beacon data processing failed', [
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
}
