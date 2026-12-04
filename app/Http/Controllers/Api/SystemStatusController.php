<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MonitoredSystem;
use App\Services\MonitoredSystemServices\SystemStatusService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SystemStatusController extends Controller
{
    public const ABILITY = 'systems:status';

    public function __construct(private readonly SystemStatusService $statuses) {}

    /**
     * GET /api/v1/systems/status: up/down state of systems linked to Resolv applications.
     */
    public function index(Request $request): JsonResponse
    {
        if (! $request->user()->tokenCan(self::ABILITY)) {
            return response()->json(['message' => 'This token lacks the '.self::ABILITY.' ability.'], 403);
        }

        $this->authorize('viewAny', MonitoredSystem::class);

        $validated = $request->validate([
            'application' => ['nullable', 'string', 'max:2000'],
        ]);

        $applications = array_values(array_filter(array_map('trim', explode(',', $validated['application'] ?? ''))));

        return response()->json([
            'data' => $this->statuses->forApplications($applications),
            'generated_at' => now()->toIso8601String(),
        ]);
    }
}
