<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\EmailMailbox;
use App\Models\EmailRoutingRule;
use App\Models\MonitoredSystem;
use App\Models\Role;
use App\Models\SecurityFinding;
use App\Models\Server;
use App\Policies\EmailMailboxPolicy;
use App\Policies\EmailRoutingRulePolicy;
use App\Services\Security\FindingSource;
use App\Services\Security\SecurityFindingService;
use App\Services\Security\Sources\AppSettingsSource;
use App\Services\Security\Sources\BeaconXVersionSource;
use App\Services\Security\Sources\DebugModeSource;
use App\Services\Security\Sources\ExpirySource;
use App\Services\Security\Sources\ExposedFilesSource;
use App\Services\Security\Sources\GitHubAlertsSource;
use App\Services\Security\Sources\HostExposureSource;
use App\Services\Security\Sources\NpmAdvisorySource;
use App\Services\Security\Sources\OsUpdatesSource;
use App\Services\Security\Sources\RuntimeVersionSource;
use App\Services\Security\Sources\SiteScanSource;
use App\Services\Security\Sources\VulnerablePackagesSource;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    private const BEACON_REPORTS_PER_MINUTE = 60;

    /** A busy group sends a few updates a second at most; Telegram retries what we refuse. */
    private const TELEGRAM_UPDATES_PER_MINUTE = 300;

    /** "Run check now": one check per site this often, per user. */
    private const SITE_CHECK_COOLDOWN_SECONDS = 30;

    /** "Run check now": at most this many checks a minute per user, across sites. */
    private const SITE_CHECKS_PER_MINUTE = 10;

    /**
     * The sources security:evaluate runs, in order.
     *
     * @var list<class-string<FindingSource>>
     */
    private const SECURITY_FINDING_SOURCES = [
        VulnerablePackagesSource::class,
        RuntimeVersionSource::class,
        BeaconXVersionSource::class,
        DebugModeSource::class,
        OsUpdatesSource::class,
        ExpirySource::class,
        GitHubAlertsSource::class,
        SiteScanSource::class,
        AppSettingsSource::class,
        ExposedFilesSource::class,
        HostExposureSource::class,
        NpmAdvisorySource::class,
    ];

    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->tag(self::SECURITY_FINDING_SOURCES, SecurityFindingService::SOURCE_TAG);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Vite::prefetch(concurrency: 3);

        // Short, stable subject_type values for security_findings, not class names.
        Relation::morphMap([
            SecurityFinding::SUBJECT_SITE => MonitoredSystem::class,
            SecurityFinding::SUBJECT_SERVER => Server::class,
        ]);

        // Rolling back or refreshing would run old down() methods that drop history
        // tables (e.g. health_logs), so these commands must never run in production.
        DB::prohibitDestructiveCommands($this->app->isProduction());

        // Agents report about once a minute but flush a backlog in bursts after an outage;
        // the limit leaves room for that while stopping token-guessing floods.
        RateLimiter::for('beacon', function (Request $request): Limit {
            $token = $request->header('X-Beacon-Token');

            return $token
                ? Limit::perMinute(self::BEACON_REPORTS_PER_MINUTE)->by('beacon:'.hash('sha256', $token))
                : Limit::perMinute(self::BEACON_REPORTS_PER_MINUTE)->by('beacon-ip:'.$request->ip());
        });

        // Updates for one bot: enough for a busy chat, not for a flood of forged posts.
        RateLimiter::for('telegram-webhook', function (Request $request): Limit {
            $config = $request->route('telegramConfig');
            $key = is_object($config) ? $config->getKey() : (string) $config;

            return Limit::perMinute(self::TELEGRAM_UPDATES_PER_MINUTE)->by('telegram-webhook:'.$key);
        });

        // On-demand HTTP checks hit real sites: one per site per cooldown, and a
        // per-user cap. Over the limit, go back with a message instead of a bare 429.
        RateLimiter::for('site-check', function (Request $request): array {
            $site = $request->route('monitoredSite');
            $siteKey = is_object($site) ? $site->getKey() : $site;
            $userKey = $request->user()?->getAuthIdentifier() ?? $request->ip();
            $tooSoon = fn () => back()->with('error', 'That site was checked a moment ago. Try again in a few seconds.');
            $tooMany = fn () => back()->with('error', 'Too many checks in a minute. Try again shortly.');

            return [
                Limit::perSecond(1, self::SITE_CHECK_COOLDOWN_SECONDS)->by("site-check:{$userKey}:{$siteKey}")->response($tooSoon),
                Limit::perMinute(self::SITE_CHECKS_PER_MINUTE)->by("site-check-user:{$userKey}")->response($tooMany),
            ];
        });

        // Use our custom Role model with Spatie Permission
        config(['permission.models.role' => Role::class]);

        Gate::policy(EmailMailbox::class, EmailMailboxPolicy::class);
        Gate::policy(EmailRoutingRule::class, EmailRoutingRulePolicy::class);
    }
}
