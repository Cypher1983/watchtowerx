<?php

declare(strict_types=1);

namespace App\Services\Security;

use App\Models\MonitoredSystem;
use App\Models\SecurityFinding;
use App\Models\Server;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * The open security findings shown on a site page (the site's own and its
 * server's, which affect it) and on a server page (the server's own and its
 * sites'), worst first, with counts, a grade and what the grade means.
 */
class SecurityPanelService
{
    /** What each source's findings are about, for the page. */
    private const SOURCE_LABELS = [
        'composer_advisory' => 'Composer package',
        'npm_advisory' => 'npm package',
        'runtime_version' => 'Software version',
        'beaconx_version' => 'BeaconX agent',
        'debug_mode' => 'App settings',
        'os_updates' => 'OS updates',
        'expiry' => 'Certificate and domain',
        'github_alerts' => 'GitHub',
        'site_scan' => 'Site scan',
        'app_settings' => 'PHP and session',
        'exposed_files' => 'Exposed files',
        'host_exposure' => 'Open ports and SSH',
    ];

    /**
     * @return array{grade: string, counts: array<string, int>, findings: list<array<string, mixed>>, evaluated_at: ?string, legend: array{grades: list<array{grade: string, rule: string}>, next_step: ?string, includes_related: bool}}
     */
    public function forSite(MonitoredSystem $site): array
    {
        return $this->panel(SecurityFinding::open()->where(function (Builder $query) use ($site) {
            $query->where(fn (Builder $q) => $q->where('subject_type', SecurityFinding::SUBJECT_SITE)->where('subject_id', $site->id));

            if ($site->server_id !== null) {
                $query->orWhere(fn (Builder $q) => $q->where('subject_type', SecurityFinding::SUBJECT_SERVER)->where('subject_id', $site->server_id));
            }
        }), includesRelated: $site->server_id !== null);
    }

    /**
     * @return array{grade: string, counts: array<string, int>, findings: list<array<string, mixed>>, evaluated_at: ?string, legend: array{grades: list<array{grade: string, rule: string}>, next_step: ?string, includes_related: bool}}
     */
    public function forServer(Server $server): array
    {
        $siteIds = $server->monitoredSystems()->pluck('id')->all();

        return $this->panel(SecurityFinding::open()->where(function (Builder $query) use ($server, $siteIds) {
            $query->where(fn (Builder $q) => $q->where('subject_type', SecurityFinding::SUBJECT_SERVER)->where('subject_id', $server->id));

            if ($siteIds !== []) {
                $query->orWhere(fn (Builder $q) => $q->where('subject_type', SecurityFinding::SUBJECT_SITE)->whereIn('subject_id', $siteIds));
            }
        }), includesRelated: $siteIds !== []);
    }

    /**
     * @param  Builder<SecurityFinding>  $query
     * @param  bool  $includesRelated  whether a site's server, or a server's sites, count towards the grade
     * @return array{grade: string, counts: array<string, int>, findings: list<array<string, mixed>>, evaluated_at: ?string, legend: array{grades: list<array{grade: string, rule: string}>, next_step: ?string, includes_related: bool}}
     */
    private function panel(Builder $query, bool $includesRelated): array
    {
        /** @var Collection<int, SecurityFinding> $findings */
        $findings = $query->with('subject')->get()
            ->sortBy([
                fn (SecurityFinding $a, SecurityFinding $b) => SecurityFinding::rank($b->severity) <=> SecurityFinding::rank($a->severity),
                fn (SecurityFinding $a, SecurityFinding $b) => $a->first_seen_at <=> $b->first_seen_at,
            ])
            ->values();

        $counts = array_fill_keys(array_reverse(SecurityFinding::SEVERITIES), 0);

        foreach ($findings as $finding) {
            $counts[$finding->severity] = ($counts[$finding->severity] ?? 0) + 1;
        }

        return [
            'grade' => SecurityGrade::for($counts),
            'counts' => $counts,
            'findings' => $findings->map(fn (SecurityFinding $finding) => $this->row($finding))->all(),
            'evaluated_at' => Cache::get(SecurityFindingService::EVALUATED_AT_CACHE_KEY),
            'legend' => [
                'grades' => SecurityGrade::legend(),
                'next_step' => SecurityGrade::nextStep($counts),
                'includes_related' => $includesRelated,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function row(SecurityFinding $finding): array
    {
        $details = $finding->details ?? [];
        // A soft-deleted subject is not loaded.
        $subject = $finding->subject;

        return [
            'id' => $finding->id,
            'source' => $finding->source,
            'source_label' => self::SOURCE_LABELS[$finding->source] ?? $finding->source,
            'severity' => $finding->severity,
            'title' => $finding->title,
            'recommendation' => $finding->recommendation,
            'subject' => [
                'type' => $finding->subject_type,
                'id' => $finding->subject_id,
                'name' => $subject instanceof MonitoredSystem || $subject instanceof Server ? $subject->name : null,
            ],
            // Only what the page shows: a link out and the advisories behind a package.
            'link' => is_string($details['link'] ?? null) ? $details['link'] : null,
            'advisories' => is_array($details['advisories'] ?? null) ? $details['advisories'] : [],
            'first_seen_at' => $finding->first_seen_at->toIso8601String(),
            'reopened_count' => $finding->reopened_count,
        ];
    }
}
