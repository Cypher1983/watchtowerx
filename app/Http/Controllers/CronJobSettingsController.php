<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\MonitoredSystem;
use App\Models\MonitoredSystemCronJob;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Saves the settings of one of a site's cron jobs, for those who may update
 * the site. Only the settings change: the run fields follow the beacon.
 */
class CronJobSettingsController extends Controller
{
    /** A job may be given up to a month to succeed. */
    private const MAX_SUCCEED_WITHIN_HOURS = 720;

    /** A run may be allowed up to a week. */
    private const MAX_RUN_MINUTES = 10080;

    private const MAX_TEXT_LENGTH = 100;

    public function __invoke(Request $request, MonitoredSystem $monitoredSite, MonitoredSystemCronJob $cronJob): RedirectResponse
    {
        $this->authorize('manageCronJobs', $monitoredSite);
        abort_unless($cronJob->monitored_system_id === $monitoredSite->id, 404);

        $validated = $request->validate([
            'display_name' => ['nullable', 'string', 'max:'.self::MAX_TEXT_LENGTH],
            'owner' => ['nullable', 'string', 'max:'.self::MAX_TEXT_LENGTH],
            'criticality' => ['required', Rule::in(MonitoredSystemCronJob::CRITICALITIES)],
            'notify_on_success' => ['required', 'boolean'],
            'must_succeed_within_hours' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_SUCCEED_WITHIN_HOURS],
            'max_run_minutes' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_RUN_MINUTES],
            'muted' => ['required', 'boolean'],
        ]);

        $cronJob->update(array_intersect_key($validated, array_flip(MonitoredSystemCronJob::SETTINGS)));

        return back()->with('success', "Settings for {$cronJob->label()} saved.");
    }
}
