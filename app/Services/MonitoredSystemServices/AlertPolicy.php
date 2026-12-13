<?php

declare(strict_types=1);

namespace App\Services\MonitoredSystemServices;

use App\Enums\Environment;
use App\Models\EnvironmentAlertPolicy;
use App\Models\MonitoredSystem;
use App\Services\TelegramService;
use Illuminate\Support\Facades\Cache;

/**
 * Whether an alert goes out on a channel: the global Telegram and email switches,
 * then the system's environment's policy (Settings > Alerts by environment).
 * A system without an environment alerts as Production does.
 */
class AlertPolicy
{
    /** Versioned: the cached shape gained telegram_config_id. */
    private const CACHE_KEY = 'environment_alert_policies.v2';

    private const CACHE_SECONDS = 3600;

    /** Used when an environment has no row: production loud, the rest quieter. */
    private const FALLBACK = [
        'production' => ['telegram' => true, 'email' => true, 'sound' => true, 'telegram_config_id' => null],
        'other' => ['telegram' => false, 'email' => true, 'sound' => false, 'telegram_config_id' => null],
    ];

    public function telegram(MonitoredSystem $system): bool
    {
        return is_feature_enabled('send_monitored_site_notifications') && $this->allows($system->environment(), 'telegram');
    }

    public function email(MonitoredSystem $system): bool
    {
        return is_feature_enabled('send_monitored_site_email') && $this->allows($system->environment(), 'email');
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
     * @return list<array{environment: string, telegram: bool, email: bool, sound: bool, telegram_config_id: ?int}>
     */
    public function all(): array
    {
        return array_map(fn (Environment $environment) => [
            'environment' => $environment->value,
            ...$this->channels($environment),
        ], Environment::cases());
    }

    /**
     * The Telegram channel chosen for a system's environment (Production for
     * none), or null to use the monitoring alerts channel.
     */
    public function telegramConfigIdFor(MonitoredSystem $system): ?int
    {
        return $this->channels($system->environment() ?? Environment::Production)['telegram_config_id'];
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
     * @return array{telegram: bool, email: bool, sound: bool, telegram_config_id: ?int}
     */
    private function channels(Environment $environment): array
    {
        $stored = Cache::remember(self::CACHE_KEY, self::CACHE_SECONDS, fn (): array => EnvironmentAlertPolicy::query()
            ->get()
            ->mapWithKeys(fn (EnvironmentAlertPolicy $policy) => [$policy->environment->value => $policy->only([...EnvironmentAlertPolicy::CHANNELS, 'telegram_config_id'])])
            ->all());

        return $stored[$environment->value] ?? self::FALLBACK[$environment->isProduction() ? 'production' : 'other'];
    }
}
