<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The kinds of Telegram message Settings can give a channel of their own, as
 * stored in telegram_alert_routes.
 */
enum TelegramAlertType: string
{
    case DailyDigest = 'daily_digest';
    case SecurityFindings = 'security_findings';
    case SelfHealth = 'self_health';

    public function label(): string
    {
        return match ($this) {
            self::DailyDigest => 'Daily digest',
            self::SecurityFindings => 'Security findings',
            self::SelfHealth => 'WatchTowerX\'s own health',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::DailyDigest => 'The morning summary; its email is separate',
            self::SecurityFindings => 'New high and critical findings, while security alerts are on',
            self::SelfHealth => 'The queue worker stopped or is back',
        };
    }
}
