<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The kinds of Telegram message Settings can give a channel of their own, as
 * stored in telegram_alert_routes.
 */
enum TelegramAlertType: string
{
    case Outages = 'outages';
    case BeaconSilent = 'beacon_silent';
    case Resources = 'resources';
    case Workload = 'workload';
    case CronProblems = 'cron_problems';
    case CronSuccesses = 'cron_successes';
    case Expiry = 'expiry';
    case DailyDigest = 'daily_digest';
    case SecurityFindings = 'security_findings';
    case SelfHealth = 'self_health';

    public function label(): string
    {
        return match ($this) {
            self::Outages => 'Outages',
            self::BeaconSilent => 'Agent silent',
            self::Resources => 'CPU, RAM and disk',
            self::Workload => 'Database and queue',
            self::CronProblems => 'Cron job problems',
            self::CronSuccesses => 'Cron job successes',
            self::Expiry => 'Certificates and domains',
            self::DailyDigest => 'Daily digest',
            self::SecurityFindings => 'Security findings',
            self::SelfHealth => 'WatchTowerX\'s own health',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Outages => 'A site or server is down, a reminder, and its recovery, in one thread',
            self::BeaconSilent => 'BeaconX stopped reporting',
            self::Resources => 'A level was reached',
            self::Workload => 'Database unreachable or nearly full of connections, a queue backlog, failed jobs',
            self::CronProblems => 'Failed, overdue, too long or no success in time, and recovered',
            self::CronSuccesses => 'Quiet notes for the jobs that ask for them',
            self::Expiry => '30, 14 and 7 days before, and on expiry',
            self::DailyDigest => 'The morning summary; its email is separate',
            self::SecurityFindings => 'New high and critical findings, while security alerts are on',
            self::SelfHealth => 'The queue worker stopped or is back',
        };
    }

    /** Whether it is about one site or server rather than the whole fleet in one message. */
    public function isAboutSystem(): bool
    {
        return ! in_array($this, [self::DailyDigest, self::SecurityFindings, self::SelfHealth], true);
    }

    /**
     * What a channel can be chosen for: every environment, and each one when
     * the type is about a system.
     *
     * @return list<string>
     */
    public function environments(): array
    {
        return $this->isAboutSystem()
            ? [Environment::ALL, ...array_column(Environment::cases(), 'value')]
            : [Environment::ALL];
    }
}
