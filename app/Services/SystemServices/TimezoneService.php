<?php

declare(strict_types=1);

namespace App\Services\SystemServices;

use Carbon\Carbon;
use Illuminate\Support\Facades\Config;

class TimezoneService
{
    /** How pages show a date and time: 21 Nov 2026 14:05 (useDateTime's formatDateTime). */
    public const DISPLAY_DATETIME = 'd M Y H:i';

    /** How pages show a date: 21 Nov 2026 (useDateTime's formatDate). */
    public const DISPLAY_DATE = 'd M Y';

    /**
     * Get the application timezone
     */
    public static function getAppTimezone(): string
    {
        return Config::get('app.timezone', 'UTC');
    }

    /**
     * Convert UTC time to application timezone
     */
    public static function toAppTimezone($datetime, ?string $format = null): Carbon|string
    {
        if (!$datetime) {
            return $datetime;
        }

        $carbon = $datetime instanceof Carbon ? $datetime : Carbon::parse($datetime);
        $converted = $carbon->setTimezone(self::getAppTimezone());

        return $format ? $converted->format($format) : $converted;
    }

    /**
     * Convert application timezone to UTC
     */
    public static function toUtc($datetime): ?Carbon
    {
        if (!$datetime) {
            return null;
        }

        $carbon = $datetime instanceof Carbon ? $datetime : Carbon::parse($datetime);
        return $carbon->utc();
    }

    /**
     * Get current time in application timezone
     */
    public static function now(?string $format = null): Carbon|string
    {
        $now = Carbon::now(self::getAppTimezone());
        return $format ? $now->format($format) : $now;
    }

    /**
     * Format datetime for display in application timezone
     */
    public static function formatForDisplay($datetime, string $format = 'Y-m-d H:i:s'): string
    {
        if (!$datetime) {
            return '';
        }

        return self::toAppTimezone($datetime, $format);
    }

    /**
     * Format datetime for Telegram messages
     */
    public static function formatForTelegram($datetime): string
    {
        if (!$datetime) {
            return '';
        }

        $converted = self::toAppTimezone($datetime);
        $timezone = self::getAppTimezone();

        return $converted->format('Y-m-d H:i:s') . " {$timezone}";
    }

    /**
     * Get a list of common timezones for configuration
     */
    public static function getCommonTimezones(): array
    {
        return [
            'UTC' => 'UTC',
            'America/New_York' => 'Eastern Time (US & Canada)',
            'America/Chicago' => 'Central Time (US & Canada)',
            'America/Denver' => 'Mountain Time (US & Canada)',
            'America/Los_Angeles' => 'Pacific Time (US & Canada)',
            'Europe/London' => 'London',
            'Europe/Paris' => 'Paris',
            'Europe/Berlin' => 'Berlin',
            'Europe/Rome' => 'Rome',
            'Europe/Madrid' => 'Madrid',
            'Asia/Tokyo' => 'Tokyo',
            'Asia/Shanghai' => 'Shanghai',
            'Asia/Kolkata' => 'Mumbai, Kolkata, New Delhi',
            'Asia/Dubai' => 'Dubai',
            'Australia/Sydney' => 'Sydney',
            'Australia/Melbourne' => 'Melbourne',
            'Africa/Cairo' => 'Cairo',
            'Africa/Johannesburg' => 'Johannesburg, Cape Town',
            'Pacific/Auckland' => 'Auckland',
        ];
    }
}
