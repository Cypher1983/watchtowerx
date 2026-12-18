<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\MaintenanceSchedule;
use App\Models\MonitoredSystem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Adds, pauses and removes a site's recurring maintenance windows, for those
 * who may update the site.
 */
class MaintenanceSchedulesController extends Controller
{
    /** A window lasts at most a day. */
    private const MAX_DURATION_MINUTES = 1440;

    private const LAST_WEEKDAY = 6;

    public function store(Request $request, MonitoredSystem $monitoredSite): RedirectResponse
    {
        $this->authorize('manageMaintenance', $monitoredSite);

        $validated = $request->validate([
            'days' => ['required', 'array', 'min:1'],
            'days.*' => ['integer', 'distinct', 'between:0,'.self::LAST_WEEKDAY],
            'starts_at' => ['required', 'date_format:H:i'],
            'duration_minutes' => ['required', 'integer', 'min:1', 'max:'.self::MAX_DURATION_MINUTES],
            'suppress_status_flips' => ['sometimes', 'boolean'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $days = array_map('intval', $validated['days']);
        sort($days);

        $monitoredSite->maintenanceSchedules()->create([
            ...$validated,
            'days' => $days,
            'suppress_status_flips' => (bool) ($validated['suppress_status_flips'] ?? false),
        ]);

        return back()->with('success', 'Recurring maintenance window added.');
    }

    public function toggle(MonitoredSystem $monitoredSite, MaintenanceSchedule $schedule): RedirectResponse
    {
        $this->authorize('manageMaintenance', $monitoredSite);
        abort_unless($schedule->monitored_system_id === $monitoredSite->id, 404);

        $schedule->update(['is_active' => ! $schedule->is_active]);

        return back()->with('success', $schedule->is_active ? 'Recurring window resumed.' : 'Recurring window paused.');
    }

    public function destroy(MonitoredSystem $monitoredSite, MaintenanceSchedule $schedule): RedirectResponse
    {
        $this->authorize('manageMaintenance', $monitoredSite);
        abort_unless($schedule->monitored_system_id === $monitoredSite->id, 404);

        $schedule->delete();

        return back()->with('success', 'Recurring window removed.');
    }
}
