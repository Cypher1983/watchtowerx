<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\MonitoredSystem;
use App\Models\TelegramConfig;
use App\Models\User;
use App\Services\MonitoredSystemServices\SiteAlertMessage;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * Answers the bot's chat commands, in a private chat or a group. The sender
 * must have linked their Telegram account and may see what their WatchTowerX
 * user may see: the commands need the right to view sites.
 */
class TelegramCommandHandler
{
    /** Shown in Telegram's command menu (setMyCommands) and by /help. */
    public const COMMANDS = [
        'status' => 'How many sites are down, and which',
        'down' => 'Every site down now, with the cause',
        'help' => 'What this bot can do',
    ];

    /** /status lists this many down sites; /down lists more. */
    private const STATUS_LISTED = 10;

    private const DOWN_LISTED = 30;

    public function __construct(
        private readonly TelegramService $telegram,
        private readonly TelegramLinkService $links,
    ) {}

    /**
     * The MarkdownV2 answer, or null when the text is not one of our commands
     * (or is addressed to another bot).
     *
     * @param  array<string, mixed>  $message
     */
    public function reply(string $configName, array $message): ?string
    {
        $command = is_string($message['text'] ?? null) ? $this->command($configName, $message['text']) : null;

        if ($command === null) {
            return null;
        }

        if ($command === 'help') {
            return $this->help();
        }

        $user = $this->userFor($message['from']['id'] ?? null);

        if ($user === null) {
            return $this->escape('Link your Telegram account from your WatchTowerX profile to use commands:')."\n"
                .$this->link('Open my profile', route('profile.edit'));
        }

        if (! Gate::forUser($user)->allows('viewAny', MonitoredSystem::class)) {
            return $this->escape('You may not view sites in WatchTowerX.');
        }

        return $command === 'status' ? $this->status() : $this->down();
    }

    /**
     * "/status", "/status@OurBot" or "/status extra" → "status". Another
     * bot's "/status@TheirBot" in a shared group is not ours.
     */
    private function command(string $configName, string $text): ?string
    {
        if (! preg_match('/^\/([a-z]+)(?:@(\w+))?(?:\s|$)/i', trim($text), $m)) {
            return null;
        }

        $command = strtolower($m[1]);

        if (! array_key_exists($command, self::COMMANDS)) {
            return null;
        }

        if (isset($m[2])) {
            $bot = TelegramConfig::where('name', $configName)->first();
            $ours = $bot ? $this->links->botUsernameFor($bot) : null;

            if ($ours === null || strcasecmp($ours, $m[2]) !== 0) {
                return null;
            }
        }

        return $command;
    }

    private function status(): string
    {
        $total = MonitoredSystem::where('is_active', true)->count();
        $inMaintenance = MonitoredSystem::where('is_active', true)
            ->where('maintenance_starts_at', '<=', now())
            ->where('maintenance_ends_at', '>=', now())
            ->count();
        $down = $this->downSites();

        $lines = ['📊 *'.$this->escape('WatchTowerX status').'*'];

        if ($down->isEmpty()) {
            $lines[] = '✅ '.$this->escape("All {$total} sites are up.");
        } else {
            $lines[] = '*Down:* '.$this->escape("{$down->count()} of {$total}");
            array_push($lines, ...$this->siteLines($down, self::STATUS_LISTED, false));
        }

        if ($inMaintenance > 0) {
            $lines[] = '*'.$this->escape('In maintenance:').'* '.$inMaintenance;
        }

        $lines[] = $this->link('Open the dashboard', route('dashboard'));

        return implode("\n", $lines);
    }

    private function down(): string
    {
        $down = $this->downSites();

        if ($down->isEmpty()) {
            return '✅ '.$this->escape('Nothing is down.');
        }

        return implode("\n", [
            '🚨 *'.$this->escape($down->count() === 1 ? '1 site down' : "{$down->count()} sites down").'*',
            ...$this->siteLines($down, self::DOWN_LISTED, true),
        ]);
    }

    /**
     * Longest down first; those without a down time last.
     *
     * @return Collection<int, MonitoredSystem>
     */
    private function downSites(): Collection
    {
        return MonitoredSystem::downNow()
            ->with('outageAcknowledgedBy:id,name')
            ->get()
            ->sortBy(fn (MonitoredSystem $site): int => $site->last_downtime_at?->getTimestamp() ?? PHP_INT_MAX)
            ->values();
    }

    /**
     * "• [Portal](url) · 30 min · 👀 Ann · cause", at most $max, then "…and N more".
     *
     * @param  Collection<int, MonitoredSystem>  $sites
     * @return list<string>
     */
    private function siteLines(Collection $sites, int $max, bool $withCause): array
    {
        $lines = $sites->take($max)->map(function (MonitoredSystem $site) use ($withCause): string {
            $parts = [$this->link($site->name, route('monitored-sites.show', $site->id))];

            if ($site->last_downtime_at !== null) {
                $parts[] = $this->escape(SiteAlertMessage::duration(max(0, (int) $site->last_downtime_at->diffInMinutes(now()))));
            }

            if ($site->isOutageAcknowledged()) {
                $parts[] = '👀 '.$this->escape($site->outageAcknowledgedBy->name ?? 'acknowledged');
            }

            if ($withCause && filled($site->last_error)) {
                $parts[] = $this->escape((string) $site->last_error);
            }

            return '• '.implode(' · ', $parts);
        })->values()->all();

        if ($sites->count() > $max) {
            $lines[] = $this->escape('…and '.($sites->count() - $max).' more');
        }

        return $lines;
    }

    private function help(): string
    {
        $lines = [$this->escape('Commands:')];

        foreach (self::COMMANDS as $command => $description) {
            $lines[] = $this->escape("/{$command} · {$description}");
        }

        return implode("\n", $lines);
    }

    private function userFor(mixed $telegramUserId): ?User
    {
        return is_int($telegramUserId)
            ? User::active()->where('telegram_user_id', $telegramUserId)->first()
            : null;
    }

    private function link(string $label, string $url): string
    {
        return '['.$this->escape($label).']('.str_replace(['\\', ')'], ['\\\\', '\\)'], $url).')';
    }

    private function escape(string $text): string
    {
        return $this->telegram->escapeMarkdownV2($text);
    }
}
