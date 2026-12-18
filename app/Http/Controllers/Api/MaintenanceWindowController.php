<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MonitoredSystem;
use App\Services\MonitoredSystemServices\MaintenanceWindowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Lets a deploy pipeline mute a system's alerts while it deploys: start a
 * window before the deploy, end it after. The window ends by itself after
 * the minutes given, so a pipeline that dies halfway cannot mute it for good.
 */
class MaintenanceWindowController extends Controller
{
    public const ABILITY = 'maintenance:write';

    private const MAX_MINUTES = 120;

    public function __construct(private readonly MaintenanceWindowService $windows) {}

    /**
     * POST /api/v1/systems/{system}/maintenance: open (or extend) a window from now.
     */
    public function store(Request $request, MonitoredSystem $system): JsonResponse
    {
        if ($denied = $this->denied($request, $system)) {
            return $denied;
        }

        $validated = $request->validate([
            'minutes' => ['required', 'integer', 'min:1', 'max:'.self::MAX_MINUTES],
            'suppress_status_flips' => ['sometimes', 'boolean'],
        ]);

        $system = $this->windows->start($system, (int) $validated['minutes'], (bool) ($validated['suppress_status_flips'] ?? false));

        return $this->window($system);
    }

    /**
     * DELETE /api/v1/systems/{system}/maintenance: end a running window now.
     */
    public function destroy(Request $request, MonitoredSystem $system): JsonResponse
    {
        if ($denied = $this->denied($request, $system)) {
            return $denied;
        }

        return $this->window($this->windows->end($system));
    }

    private function denied(Request $request, MonitoredSystem $system): ?JsonResponse
    {
        if (! $request->user()->tokenCan(self::ABILITY)) {
            return response()->json(['message' => 'This token lacks the '.self::ABILITY.' ability.'], 403);
        }

        $this->authorize('manageMaintenance', $system);

        return null;
    }

    private function window(MonitoredSystem $system): JsonResponse
    {
        return response()->json(['data' => [
            'system_id' => $system->id,
            'in_maintenance' => $system->isInMaintenance(),
            'starts_at' => $system->maintenance_starts_at?->toIso8601String(),
            'ends_at' => $system->maintenance_ends_at?->toIso8601String(),
            'suppress_alerts' => $system->maintenance_suppress_alerts,
            'suppress_status_flips' => $system->maintenance_suppress_status_flips,
        ]]);
    }
}
