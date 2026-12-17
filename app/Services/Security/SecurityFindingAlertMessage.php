<?php

declare(strict_types=1);

namespace App\Services\Security;

use App\Models\MonitoredSystem;
use App\Models\SecurityFinding;
use App\Models\Server;
use App\Services\TelegramService;
use Illuminate\Support\Collection;

/**
 * Writes the Telegram alert (MarkdownV2) for new security findings: worst
 * first, each with its site or server linked, cut to MAX_ITEMS findings.
 */
class SecurityFindingAlertMessage
{
    private const MAX_ITEMS = 10;

    private const ICONS = ['critical' => '🔴', 'high' => '🟠', 'medium' => '🟡', 'low' => '⚪'];

    public function __construct(
        private readonly TelegramService $telegram,
    ) {}

    /**
     * @param  Collection<int, SecurityFinding>  $findings  with their subject loaded
     */
    public function telegram(Collection $findings): string
    {
        $sorted = $findings->sortBy([
            fn (SecurityFinding $a, SecurityFinding $b) => SecurityFinding::rank($b->severity) <=> SecurityFinding::rank($a->severity),
            fn (SecurityFinding $a, SecurityFinding $b) => strcmp($this->subjectName($a), $this->subjectName($b)),
        ])->values();

        $lines = $sorted->take(self::MAX_ITEMS)->map(fn (SecurityFinding $finding): string => (self::ICONS[$finding->severity] ?? '•').' *'.$this->escape(ucfirst($finding->severity)).'* · '
            .$this->subject($finding)."\n".$this->escape($finding->title))->all();

        if ($sorted->count() > self::MAX_ITEMS) {
            $lines[] = $this->escape('…and '.($sorted->count() - self::MAX_ITEMS).' more');
        }

        $count = $sorted->count();
        $title = $count === 1 ? 'New security finding' : "{$count} new security findings";

        return ">──────────────────────\n>🛡️ *".$this->escape($title)."*\n>──────────────────────\n\n".
            implode("\n\n", $lines)."\n\n".
            $this->link('Open the security overview', route('security.index'));
    }

    /** The site or server, linked; a subject deleted since is named only. */
    private function subject(SecurityFinding $finding): string
    {
        $subject = $finding->subject;

        return match (true) {
            $subject instanceof MonitoredSystem => $this->link((string) $subject->name, route('monitored-sites.show', $subject)),
            $subject instanceof Server => $this->link((string) $subject->name, route('servers.show', $subject)),
            default => $this->escape($this->subjectName($finding)),
        };
    }

    private function subjectName(SecurityFinding $finding): string
    {
        $subject = $finding->subject;

        return $subject instanceof MonitoredSystem || $subject instanceof Server
            ? (string) $subject->name
            : ucfirst($finding->subject_type).' #'.$finding->subject_id;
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
