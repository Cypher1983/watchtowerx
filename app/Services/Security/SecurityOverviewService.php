<?php

declare(strict_types=1);

namespace App\Services\Security;

use App\Enums\Environment;
use App\Models\MonitoredSystem;
use App\Models\SecurityFinding;
use App\Models\Server;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class SecurityOverviewService
{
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
     * @param  array{severity?: ?string, source?: ?string, environment?: ?string}  $filters
     * @return array<string, mixed>
     */
    public function overview(array $filters): array
    {
        /** @var Collection<int, SecurityFinding> $findings */
        $findings = SecurityFinding::open()->with('subject')->get();

        $severity = $filters['severity'] ?? null;
        $source = $filters['source'] ?? null;
        $environment = $filters['environment'] ?? null;

        $rows = $findings
            ->filter(fn (SecurityFinding $finding): bool => $severity === null || $finding->severity === $severity)
            ->filter(fn (SecurityFinding $finding): bool => $source === null || $finding->source === $source)
            ->filter(fn (SecurityFinding $finding): bool => $this->matchesEnvironment($finding, $environment))
            ->sortBy([
                fn (SecurityFinding $a, SecurityFinding $b) => SecurityFinding::rank($b->severity) <=> SecurityFinding::rank($a->severity),
                fn (SecurityFinding $a, SecurityFinding $b) => $a->first_seen_at <=> $b->first_seen_at,
            ])
            ->values()
            ->map(fn (SecurityFinding $finding): array => $this->row($finding))
            ->all();

        $counts = array_fill_keys(SecurityFinding::SEVERITIES, 0);

        foreach ($findings as $finding) {
            if ($this->matchesEnvironment($finding, $environment) && ($source === null || $finding->source === $source)) {
                $counts[$finding->severity] = ($counts[$finding->severity] ?? 0) + 1;
            }
        }

        $sources = SecurityFinding::open()
            ->distinct()
            ->orderBy('source')
            ->pluck('source')
            ->map(fn (string $name): array => [
                'value' => $name,
                'label' => self::SOURCE_LABELS[$name] ?? $name,
            ])
            ->all();

        return [
            'findings' => $rows,
            'counts' => $counts,
            'sources' => $sources,
            'environments' => [
                ['value' => 'all', 'label' => 'All environments'],
                ['value' => 'production', 'label' => 'Production'],
                ['value' => 'staging', 'label' => 'Staging'],
                ['value' => 'development', 'label' => 'Development'],
            ],
            'filters' => [
                'severity' => $severity,
                'source' => $source,
                'environment' => $environment ?: 'all',
            ],
            'evaluated_at' => Cache::get(SecurityFindingService::EVALUATED_AT_CACHE_KEY),
        ];
    }

    private function matchesEnvironment(SecurityFinding $finding, ?string $environment): bool
    {
        if ($environment === null || $environment === 'all') {
            return true;
        }

        $subject = $finding->subject;

        if (! $subject instanceof MonitoredSystem && ! $subject instanceof Server) {
            return false;
        }

        $actual = Environment::fromValue($subject->env_type)?->queryValue()
            ?? Environment::DEFAULT->queryValue();

        return $actual === $environment;
    }

    /**
     * @return array<string, mixed>
     */
    private function row(SecurityFinding $finding): array
    {
        $subject = $finding->subject;
        $details = $finding->details ?? [];
        $link = is_string($details['link'] ?? null) && str_starts_with($details['link'], 'https://')
            ? $details['link']
            : null;

        $subjectData = null;

        if ($subject instanceof MonitoredSystem) {
            $subjectData = [
                'type' => SecurityFinding::SUBJECT_SITE,
                'id' => $subject->id,
                'name' => $subject->name,
                'environment' => Environment::fromValue($subject->env_type)?->queryValue()
                    ?? Environment::DEFAULT->queryValue(),
                'href' => route('monitored-sites.show', $subject),
            ];
        } elseif ($subject instanceof Server) {
            $subjectData = [
                'type' => SecurityFinding::SUBJECT_SERVER,
                'id' => $subject->id,
                'name' => $subject->name,
                'environment' => Environment::fromValue($subject->env_type)?->queryValue()
                    ?? Environment::DEFAULT->queryValue(),
                'href' => route('servers.show', $subject),
            ];
        }

        return [
            'id' => $finding->id,
            'source' => $finding->source,
            'source_label' => self::SOURCE_LABELS[$finding->source] ?? $finding->source,
            'severity' => $finding->severity,
            'title' => $finding->title,
            'recommendation' => $finding->recommendation,
            'subject' => $subjectData,
            'link' => $link,
            'advisories' => collect(is_array($details['advisories'] ?? null) ? $details['advisories'] : [])
                ->filter(fn (mixed $advisory): bool => is_array($advisory)
                    && is_string($advisory['link'] ?? null)
                    && str_starts_with($advisory['link'], 'https://'))
                ->values()
                ->all(),
            'first_seen_at' => $finding->first_seen_at->toIso8601String(),
            'reopened_count' => $finding->reopened_count,
        ];
    }
}
