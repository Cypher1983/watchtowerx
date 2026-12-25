<?php

declare(strict_types=1);

namespace App\Services\MonitoredSystemServices;

use App\Enums\Environment;
use App\Enums\TelegramAlertType;
use App\Models\EnvironmentAlertPolicy;
use App\Models\MonitoredSystem;
use App\Services\SystemServices\TimezoneService;
use App\Services\TelegramAlertRouter;
use App\Services\TelegramService;
use Illuminate\Support\Facades\Cache;

/**
 * Whether an alert goes out on a channel: the global Telegram and email switches,
 * then the system's environment's policy (Settings > Alerts by environment).
 * A system without an environment alerts as Production does.
 */
class AlertPolicy
{
    /** Versioned: the cached shape gained telegram_config_id, quiet hours, escalation, then isp_email. */
    private const CACHE_KEY = 'environment_alert_policies.v5';

    private const TIME_FORMAT = 'H:i';

    private const CACHE_SECONDS = 3600;

    /** Used when an environment has no row: production loud, the rest quieter. */
    private const FALLBACK = [
        'production' => ['telegram' => true, 'email' => true, 'sound' => true, 'isp_email' => false, 'telegram_config_id' => null, 'quiet_from' => null, 'quiet_until' => null, 'escalate_after_minutes' => null],
        'other' => ['telegram' => false, 'email' => true, 'sound' => false, 'isp_email' => false, 'telegram_config_id' => null, 'quiet_from' => null, 'quiet_until' => null, 'escalate_after_minutes' => null],
    ];

    public function __construct(
        private readonly TelegramAlertRouter $router,
    ) {}

    public function telegram(MonitoredSystem $system): bool
    {
        return is_feature_enabled('send_monitored_site_notifications') && $this->allows($system->environment(), 'telegram');
    }

    /**
     * Whether this type of alert about the system goes to Telegram. A type that
     * is off still leaves its Alert row: decide that with telegram().
     */
    public function telegramFor(MonitoredSystem $system, TelegramAlertType $type): bool
    {
        return $this->telegram($system) && ! $this->router->isOff($type, $this->environmentOf($system));
    }

    public function email(MonitoredSystem $system): bool
    {
        return is_feature_enabled('send_monitored_site_email') && $this->allows($system->environment(), 'email');
    }

    /** The environment whose policy a system follows: Production for none. */
    public function environmentOf(MonitoredSystem $system): Environment
    {
        return $system->environment() ?? Environment::Production;
    }

    /** Whether the Ops Board TV sounds an event of this environment (null: not a system's, e.g. a deploy). */
    public function sound(?string $environment): bool
    {
        return $environment === null || $this->allows(Environment::fromValue($environment), 'sound');
    }

    /**
     * The environments whose events stay silent on the TV, as their env_type values.
     *
     * @return list<string>
     */
    public function silentEnvironments(): array
    {
        return array_values(array_map(
            fn (Environment $environment) => $environment->value,
            array_filter(Environment::cases(), fn (Environment $environment) => ! $this->allows($environment, 'sound')),
        ));
    }

    /**
     * The message with a "[Staging]" first line outside production, so a
     * channel that takes several environments tells them apart.
     */
    public function tagged(MonitoredSystem $system, string $message, TelegramService $telegram): string
    {
        $environment = $system->environment();

        if ($environment === null || $environment->isProduction()) {
            return $message;
        }

        return '*'.$telegram->escapeMarkdownV2("[{$environment->value}]")."*\n".$message;
    }

    /**
     * The policies as Settings shows them, one per environment in enum order.
     *
     * @return list<array{environment: string, telegram: bool, email: bool, sound: bool, isp_email: bool, telegram_config_id: ?int, quiet_from: ?string, quiet_until: ?string, escalate_after_minutes: ?int}>
     */
    public function all(): array
    {
        return array_map(function (Environment $environment): array {
            $policy = $this->channels($environment);

            return [
                'environment' => $environment->value,
                ...$policy,
                'quiet_from' => $this->hhmm($policy['quiet_from']),
                'quiet_until' => $this->hhmm($policy['quiet_until']),
            ];
        }, Environment::cases());
    }

    /**
     * The Telegram channel chosen for a system's environment (Production for
     * none), or null to use the monitoring alerts channel.
     */
    public function telegramConfigIdFor(MonitoredSystem $system): ?int
    {
        return $this->channels($this->environmentOf($system))['telegram_config_id'];
    }

    /**
     * How many minutes an outage of this system may go unacknowledged before
     * the people on call are paged (its environment's, Production for none);
     * null: never.
     */
    public function escalateAfterMinutes(MonitoredSystem $system): ?int
    {
        return $this->channels($this->environmentOf($system))['escalate_after_minutes'];
    }

    /**
     * Whether the ISP of a system in this environment (Production for none)
     * may be emailed about its outages automatically.
     */
    public function ispEmail(MonitoredSystem $system): bool
    {
        return $this->allows($system->environment(), 'isp_email');
    }

    /**
     * Whether a Telegram alert about this system goes out without a sound: in
     * its environment's quiet hours, unless it is critical (a first down
     * alert). Nothing is held back; it only does not ring.
     */
    public function silent(MonitoredSystem $system, bool $critical = false): bool
    {
        if ($critical) {
            return false;
        }

        $policy = $this->channels($this->environmentOf($system));
        $from = $this->hhmm($policy['quiet_from']);
        $until = $this->hhmm($policy['quiet_until']);

        if ($from === null || $until === null || $from === $until) {
            return false;
        }

        $now = (string) TimezoneService::toAppTimezone(now(), self::TIME_FORMAT);

        // 22:00–06:00 crosses midnight: quiet after the start or before the end.
        return $from < $until
            ? $now >= $from && $now < $until
            : $now >= $from || $now < $until;
    }

    public static function clearCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    private function allows(?Environment $environment, string $channel): bool
    {
        return $this->channels($environment ?? Environment::Production)[$channel];
    }

    /**
     * @return array{telegram: bool, email: bool, sound: bool, isp_email: bool, telegram_config_id: ?int, quiet_from: ?string, quiet_until: ?string, escalate_after_minutes: ?int}
     */
    private function channels(Environment $environment): array
    {
        $stored = Cache::remember(self::CACHE_KEY, self::CACHE_SECONDS, fn (): array => EnvironmentAlertPolicy::query()
            ->get()
            ->mapWithKeys(fn (EnvironmentAlertPolicy $policy) => [$policy->environment->value => $policy->only([...EnvironmentAlertPolicy::CHANNELS, 'isp_email', 'telegram_config_id', 'quiet_from', 'quiet_until', 'escalate_after_minutes'])])
            ->all());

        return $stored[$environment->value] ?? self::FALLBACK[$environment->isProduction() ? 'production' : 'other'];
    }

    /** "22:00:00" (as MySQL keeps a TIME) → "22:00". */
    private function hhmm(?string $time): ?string
    {
        return $time === null ? null : substr($time, 0, 5);
    }
}
