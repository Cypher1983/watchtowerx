<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Services\MonitoredSystemServices\SiteResourceService;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The date range of a dashboard. Dates are validated (a malformed date was a
 * 500) and the range is capped, so one request cannot ask for years of history.
 */
class DashboardRangeRequest extends FormRequest
{
    public const DEFAULT_RANGE_DAYS = 30;

    /** A longer range is cut to this many days before its end date. */
    public const MAX_RANGE_DAYS = 366;

    public function authorize(): bool
    {
        return true; // Each dashboard authorizes in its controller.
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', Rule::when($this->filled('start_date'), 'after_or_equal:start_date')],
            // The site page's Resources tab window, in days.
            'resources_days' => ['nullable', 'integer', Rule::in(SiteResourceService::WINDOWS)],
        ];
    }

    /** End of the chosen day; a range ending today ends now. */
    public function endDate(Carbon $now): Carbon
    {
        if (! $this->filled('end_date')) {
            return $now->copy();
        }

        $end = Carbon::parse($this->validated('end_date'));

        return $end->isToday() ? $now->copy() : $end->endOfDay();
    }

    public function resourceDays(): int
    {
        return $this->filled('resources_days') ? (int) $this->validated('resources_days') : SiteResourceService::DEFAULT_WINDOW;
    }

    public function startDate(Carbon $endDate): Carbon
    {
        $start = $this->filled('start_date')
            ? Carbon::parse($this->validated('start_date'))->startOfDay()
            : $endDate->copy()->subDays(self::DEFAULT_RANGE_DAYS)->startOfDay();

        return $start->max($endDate->copy()->subDays(self::MAX_RANGE_DAYS)->startOfDay());
    }
}
