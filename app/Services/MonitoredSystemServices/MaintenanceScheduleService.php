<?php

declare(strict_types=1);

namespace App\Services\MonitoredSystemServices;

use App\Models\MaintenanceSchedule;
use App\Models\MonitoredSystem;
use App\Services\SystemServices\TimezoneService;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Opens recurring maintenance windows. Each run looks for schedules whose
 * window covers now and opens (or extends) the system's window until its end,
 * through MaintenanceWindowService, so alerts are muted exactly as for a window
 * set by hand. A window may cross midnight; one that started yesterday counts.
 */
class MaintenanceScheduleService
{
    private const TIME_FORMAT = 'H:i';

    /** Today's occurrence and yesterday's, for windows that cross midnight. */
    private const DAYS_BACK = [0, 1];

    public function __construct(
        private readonly MaintenanceWindowService $windows,
    ) {}

    /**
     * @return int The windows opened or extended
     */
    public function applyDue(): int
    {
        $applied = 0;

        MaintenanceSchedule::active()
            ->whereHas('system', fn ($query) => $query->where('is_active', true))
            ->with('system')
            ->get()
            ->each(function (MaintenanceSchedule $schedule) use (&$applied): void {
                if ($this->apply($schedule)) {
                    $applied++;
                }
            });

        return $applied;
    }

    /**
     * When the schedule's current window ends, or null when none covers now.
     */
    public function currentEnd(MaintenanceSchedule $schedule, ?CarbonInterface $now = null): ?Carbon
    {
        $now = Carbon::instance($now ?? now());
        $local = Carbon::instance($now)->setTimezone(TimezoneService::getAppTimezone());

        foreach (self::DAYS_BACK as $back) {
            $day = $local->copy()->startOfDay()->subDays($back);

            if (! in_array($day->dayOfWeek, $schedule->days, true)) {
                continue;
            }

            $start = $day->copy()->setTimeFromTimeString($schedule->starts_at);
            $end = $start->copy()->addMinutes($schedule->duration_minutes);

            if ($now->greaterThanOrEqualTo($start) && $now->lessThan($end)) {
                return $end;
            }
        }

        return null;
    }

    /**
     * The next time the schedule's window opens, for display.
     */
    public function nextStart(MaintenanceSchedule $schedule, ?CarbonInterface $now = null): ?Carbon
    {
        $local = Carbon::instance($now ?? now())->setTimezone(TimezoneService::getAppTimezone());

        for ($ahead = 0; $ahead <= 7; $ahead++) {
            $day = $local->copy()->startOfDay()->addDays($ahead);
            $start = $day->copy()->setTimeFromTimeString($schedule->starts_at);

            if (in_array($day->dayOfWeek, $schedule->days, true) && $start->greaterThan($local)) {
                return $start;
            }
        }

        return null;
    }

    /**
     * The site's recurring windows as the site page shows them, paused ones too.
     *
     * @return list<array{id: int, days: list<int>, starts_at: string, duration_minutes: int, suppress_status_flips: bool, is_active: bool, note: ?string, summary: string, next_start: ?string, open_now: bool}>
     */
    public function forSite(MonitoredSystem $system): array
    {
        return $system->maintenanceSchedules()
            ->orderBy('starts_at')
            ->get()
            ->map(fn (MaintenanceSchedule $schedule): array => [
                'id' => $schedule->id,
                'days' => $this->sortedDays($schedule),
                'starts_at' => Carbon::createFromTimeString($schedule->starts_at)->format(self::TIME_FORMAT),
                'duration_minutes' => $schedule->duration_minutes,
                'suppress_status_flips' => $schedule->suppress_status_flips,
                'is_active' => $schedule->is_active,
                'note' => $schedule->note,
                'summary' => $this->describe($schedule),
                'next_start' => $schedule->is_active ? $this->nextStart($schedule)?->toIso8601String() : null,
                'open_now' => $schedule->is_active && $this->currentEnd($schedule) !== null,
            ])
            ->values()
            ->all();
    }

    public function describe(MaintenanceSchedule $schedule): string
    {
        $names = array_map(fn (int $day) => Carbon::create(2026, 1, 4)->addDays($day)->format('D'), $this->sortedDays($schedule));
        $start = Carbon::createFromTimeString($schedule->starts_at)->format(self::TIME_FORMAT);

        return implode(', ', $names)." {$start} for {$schedule->duration_minutes} min";
    }

    private function apply(MaintenanceSchedule $schedule): bool
    {
        $system = $schedule->system;
        $end = $this->currentEnd($schedule);

        if ($system === null || $end === null) {
            return false;
        }

        // A one-off window someone set for later is kept: applying would overwrite it.
        if ($system->maintenance_starts_at !== null && $system->maintenance_starts_at->isFuture()) {
            return false;
        }

        // Already open until at least this window's end: nothing to do.
        if ($system->isInMaintenance() && $system->maintenance_suppress_alerts && $system->maintenance_ends_at->greaterThanOrEqualTo($end)) {
            return false;
        }

        $minutes = (int) ceil(now()->diffInSeconds($end) / 60);
        $this->windows->start($system, max(1, $minutes), $schedule->suppress_status_flips);

        return true;
    }

    /**
     * @return list<int>
     */
    private function sortedDays(MaintenanceSchedule $schedule): array
    {
        $days = $schedule->days;
        sort($days);

        return $days;
    }
}
