<?php

declare(strict_types=1);

namespace App\Services\Digest;

use App\Services\MonitoredSystemServices\SiteAlertMessage;
use App\Services\SystemServices\TimezoneService;
use App\Services\TelegramService;

/**
 * Writes the daily digest as one Telegram message (MarkdownV2): a section per
 * kind of news, each cut to MAX_ITEMS lines so the message stays well inside
 * Telegram's limit, and a single "all quiet" line when there is nothing to say.
 *
 * @phpstan-import-type Digest from DailyDigestService
 */
class DailyDigestMessage
{
    private const MAX_ITEMS = 10;

    private const DATE_FORMAT = 'D j M';

    private const SEVERITY_ICONS = ['critical' => '🔴', 'high' => '🟠'];

    public function __construct(
        private readonly TelegramService $telegram,
    ) {}

    /**
     * @param  Digest  $digest
     */
    public function telegram(array $digest): string
    {
        $date = TimezoneService::toAppTimezone($digest['to']->copy())->format(self::DATE_FORMAT);
        $sections = array_filter([
            $this->down($digest),
            $this->outages($digest),
            $this->expiring($digest),
            $this->cron($digest),
            $this->security($digest),
        ]);

        if ($sections === []) {
            $sections = [$this->escape('✅ All quiet: no outages in the last 24 hours and nothing needs attention.')];
        }

        return ">──────────────────────\n>☀️ *Daily digest* · ".$this->escape($date)."\n>──────────────────────\n\n".
            implode("\n\n", $sections)."\n\n".
            $this->escape("{$digest['sites']} sites monitored").' · '.$this->link('Open the dashboard', route('dashboard'));
    }

    /**
     * @param  Digest  $digest
     */
    private function down(array $digest): ?string
    {
        return $this->section('🔴 *Down now* '.$this->escape('('.count($digest['down']).')'), array_map(
            fn (array $site): string => '• '.$this->link($site['name'], route('monitored-sites.show', $site['id']))
                .($site['since'] !== null ? $this->escape(' · down '.SiteAlertMessage::duration((int) $site['since']->diffInMinutes($digest['to']))) : '')
                .$this->escape($site['acknowledged_by'] !== null ? ' · 👀 '.$site['acknowledged_by'] : ' · not acknowledged'),
            $digest['down'],
        ));
    }

    /**
     * @param  Digest  $digest
     */
    private function outages(array $digest): ?string
    {
        $sites = count($digest['outages']);

        return $this->section(
            '📉 *Outages, last 24 h*: '.$this->escape("{$digest['outage_total']} on {$sites} ".($sites === 1 ? 'site' : 'sites')),
            array_map(
                fn (array $site): string => '• '.$this->link($site['name'], route('monitored-sites.show', $site['id'])).$this->escape(" × {$site['count']}"),
                $digest['outages'],
            ),
        );
    }

    /**
     * @param  Digest  $digest
     */
    private function expiring(array $digest): ?string
    {
        return $this->section('⏳ *Expiring soon*', array_map(
            fn (array $item): string => '• '.$this->escape($item['name'].' '.($item['kind'] === 'ssl' ? 'certificate' : 'domain').' '.self::expiresWhen($item['days'])),
            $digest['expiring'],
        ));
    }

    /**
     * @param  Digest  $digest
     */
    private function cron(array $digest): ?string
    {
        return $this->section('⏰ *Cron jobs needing attention*', array_map(
            fn (array $job): string => '• '.$this->escape("{$job['system']}: {$job['name']} {$job['problem']}"),
            $digest['cron'],
        ));
    }

    /**
     * Open high and critical findings counted, then the new ones listed; null
     * when none are open.
     *
     * @param  Digest  $digest
     */
    private function security(array $digest): ?string
    {
        ['critical' => $critical, 'high' => $high, 'new' => $new] = $digest['security'];

        if ($critical + $high === 0) {
            return null;
        }

        $heading = '🛡️ *Security*: '.$this->escape(self::securityCounts($critical, $high).' open').' · '.$this->link('overview', route('security.index'));

        if ($new === []) {
            return $heading."\n".$this->escape('None new in the last 24 hours.');
        }

        return $this->section($heading."\n".$this->escape('New in the last 24 hours:'), array_map(
            fn (array $item): string => (self::SEVERITY_ICONS[$item['severity']] ?? '•').' '.$this->link($item['subject'], $item['url']).$this->escape(': '.$item['title']),
            $new,
        ));
    }

    /** "1 critical, 2 high", leaving out a zero. */
    public static function securityCounts(int $critical, int $high): string
    {
        return implode(', ', array_filter([
            $critical > 0 ? "{$critical} critical" : null,
            $high > 0 ? "{$high} high" : null,
        ]));
    }

    /** "expires in 7 days", "expires today", "expired 4 days ago". */
    public static function expiresWhen(int $days): string
    {
        return match (true) {
            $days === 0 => 'expires today',
            $days === 1 => 'expires tomorrow',
            $days === -1 => 'expired yesterday',
            $days < 0 => 'expired '.abs($days).' days ago',
            default => "expires in {$days} days",
        };
    }

    /**
     * A heading and its lines, the lines past MAX_ITEMS summed up; null when
     * there are none.
     *
     * @param  list<string>  $lines  already escaped
     */
    private function section(string $heading, array $lines): ?string
    {
        if ($lines === []) {
            return null;
        }

        $more = count($lines) - self::MAX_ITEMS;
        $lines = array_slice($lines, 0, self::MAX_ITEMS);

        if ($more > 0) {
            $lines[] = $this->escape("…and {$more} more");
        }

        return $heading."\n".implode("\n", $lines);
    }

    /** Inside a link target only ")" and "\" need escaping. */
    private function link(string $label, string $url): string
    {
        return '['.$this->escape($label).']('.str_replace(['\\', ')'], ['\\\\', '\\)'], $url).')';
    }

    private function escape(string $text): string
    {
        return $this->telegram->escapeMarkdownV2($text);
    }
}
