<?php

declare(strict_types=1);

namespace App\Services\Security\Sources;

use App\Enums\Environment;
use App\Models\MonitoredSystem;
use App\Services\Security\AgentFacts;
use App\Services\Security\FindingData;
use App\Services\Security\FindingSource;

/**
 * A production app running with APP_DEBUG on: its error pages show stack
 * traces, configuration and environment variables to anyone who triggers one.
 */
final class DebugModeSource implements FindingSource
{
    private const PRODUCTION_ENVIRONMENT = 'production';

    public function __construct(private readonly AgentFacts $facts) {}

    public function name(): string
    {
        return 'debug_mode';
    }

    public function collect(): iterable
    {
        foreach ($this->facts->reportingSystems() as $system) {
            $facts = $this->facts->latest($system);

            if (($facts['security']['debug_mode'] ?? null) !== true || ! $this->isProduction($system, $facts['environment'] ?? null)) {
                continue;
            }

            yield new FindingData(
                subject: $system,
                fingerprint: 'app_debug',
                severity: 'critical',
                title: 'Debug mode is on in production',
                recommendation: 'Set APP_DEBUG=false in the .env file and run php artisan config:cache. Error pages now show stack traces, settings and environment variables to visitors.',
                details: ['environment' => $facts['environment'] ?? null],
            );
        }
    }

    /**
     * The app's own APP_ENV when the agent reports it (BeaconX sends it under
     * meta); otherwise the environment the site is filed under here.
     */
    private function isProduction(MonitoredSystem $system, mixed $environment): bool
    {
        if (is_string($environment)) {
            return strtolower($environment) === self::PRODUCTION_ENVIRONMENT;
        }

        return $system->env_type === Environment::Production->value;
    }
}
