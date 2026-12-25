<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\Environment;
use App\Enums\TelegramAlertType;
use App\Models\TelegramAlertRoute;
use App\Models\TelegramConfig;
use App\Services\SystemServices\ConfigService;
use Illuminate\Support\Facades\DB;

/**
 * Which Telegram channel a type of alert goes to (Settings > Telegram). A type
 * may have one channel for every environment and another for one of them; the
 * environment's choice comes first. A choice whose channel was turned off is
 * passed over, and without any left the type goes to the default.
 */
class TelegramAlertRouter
{
    /** The channel's config name; null when the type is off or no channel is active. */
    public function channelFor(TelegramAlertType $type): ?string
    {
        return $this->isOff($type) ? null : $this->chosenChannel($type) ?? $this->monitoringChannel();
    }

    /** Whether this type of alert, in this environment, is not to be sent on Telegram at all. */
    public function isOff(TelegramAlertType $type, ?Environment $environment = null): bool
    {
        return $this->choice($type, $environment)['is_off'];
    }

    /** The active channel chosen for the type itself, or null to use the default. */
    public function chosenChannel(TelegramAlertType $type, ?Environment $environment = null): ?string
    {
        return $this->choice($type, $environment)['channel'];
    }

    public function monitoringChannel(): ?string
    {
        return $this->activeName(ConfigService::get('monitoring_telegram_config_id'));
    }

    /**
     * Saves the choices made in Settings, all or none: a channel, off, or
     * neither for the default.
     *
     * @param  list<array{alert_type: string, environment: string, telegram_config_id: ?int, is_off: bool}>  $choices
     */
    public function save(array $choices): void
    {
        DB::transaction(function () use ($choices): void {
            foreach ($choices as $choice) {
                $route = TelegramAlertRoute::firstOrCreate([
                    'alert_type' => $choice['alert_type'],
                    'environment' => $choice['environment'],
                ]);

                $route->update([
                    'telegram_config_id' => $choice['is_off'] ? null : $choice['telegram_config_id'],
                    'is_off' => $choice['is_off'],
                ]);
            }
        });
    }

    /**
     * Every type with its choices, as Settings shows them, in enum order: one
     * for every environment and, for a type about a system, one for each.
     *
     * @return list<array{type: string, label: string, description: string, about_system: bool, choices: array<string, array{telegram_config_id: ?int, is_off: bool}>}>
     */
    public function all(): array
    {
        $routes = TelegramAlertRoute::all()
            ->keyBy(fn (TelegramAlertRoute $route): string => "{$route->alert_type->value}|{$route->environment}");
        $choice = fn (TelegramAlertType $type, string $environment): array => [
            'telegram_config_id' => $routes->get("{$type->value}|{$environment}")?->telegram_config_id,
            'is_off' => $routes->get("{$type->value}|{$environment}")->is_off ?? false,
        ];

        return array_map(fn (TelegramAlertType $type): array => [
            'type' => $type->value,
            'label' => $type->label(),
            'description' => $type->description(),
            'about_system' => $type->isAboutSystem(),
            'choices' => collect($type->environments())
                ->mapWithKeys(fn (string $environment): array => [$environment => $choice($type, $environment)])
                ->all(),
        ], TelegramAlertType::cases());
    }

    /**
     * The first choice that says something: the environment's, then the one
     * for every environment.
     *
     * @return array{is_off: bool, channel: ?string}
     */
    private function choice(TelegramAlertType $type, ?Environment $environment): array
    {
        $routes = TelegramAlertRoute::where('alert_type', $type)->get()->keyBy('environment');

        foreach (array_filter([$environment?->value, Environment::ALL]) as $scope) {
            $route = $routes->get($scope);

            if ($route?->is_off) {
                return ['is_off' => true, 'channel' => null];
            }

            $channel = $this->activeName($route?->telegram_config_id);

            if ($channel !== null) {
                return ['is_off' => false, 'channel' => $channel];
            }
        }

        return ['is_off' => false, 'channel' => null];
    }

    private function activeName(?int $channelId): ?string
    {
        return $channelId === null ? null : TelegramConfig::active()->whereKey($channelId)->value('name');
    }
}
