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
 * with no choice of its own, or whose channel was turned off, goes to the
 * monitoring alerts channel.
 */
class TelegramAlertRouter
{
    /** The channel's config name; null when the type is off or no channel is active. */
    public function channelFor(TelegramAlertType $type): ?string
    {
        return $this->isOff($type) ? null : $this->chosenChannel($type) ?? $this->monitoringChannel();
    }

    /** Whether this type of alert is not to be sent on Telegram at all. */
    public function isOff(TelegramAlertType $type): bool
    {
        return $this->route($type)->is_off ?? false;
    }

    /** The active channel chosen for the type itself, or null to use the default. */
    public function chosenChannel(TelegramAlertType $type): ?string
    {
        return $this->activeName($this->route($type)?->telegram_config_id);
    }

    public function monitoringChannel(): ?string
    {
        return $this->activeName(ConfigService::get('monitoring_telegram_config_id'));
    }

    /**
     * Saves the choices made in Settings, all or none: a channel, off, or
     * neither for the default.
     *
     * @param  list<array{alert_type: string, telegram_config_id: ?int, is_off: bool}>  $choices
     */
    public function save(array $choices): void
    {
        DB::transaction(function () use ($choices): void {
            foreach ($choices as $choice) {
                $route = TelegramAlertRoute::firstOrCreate([
                    'alert_type' => $choice['alert_type'],
                    'environment' => Environment::ALL,
                ]);

                $route->update([
                    'telegram_config_id' => $choice['is_off'] ? null : $choice['telegram_config_id'],
                    'is_off' => $choice['is_off'],
                ]);
            }
        });
    }

    /**
     * Every type with its choice, as Settings shows them, in enum order.
     *
     * @return list<array{type: string, label: string, description: string, about_system: bool, telegram_config_id: ?int, is_off: bool}>
     */
    public function all(): array
    {
        $routes = TelegramAlertRoute::where('environment', Environment::ALL)->get()
            ->keyBy(fn (TelegramAlertRoute $route): string => $route->alert_type->value);

        return array_map(fn (TelegramAlertType $type): array => [
            'type' => $type->value,
            'label' => $type->label(),
            'description' => $type->description(),
            'about_system' => $type->isAboutSystem(),
            'telegram_config_id' => $routes->get($type->value)?->telegram_config_id,
            'is_off' => $routes->get($type->value)->is_off ?? false,
        ], TelegramAlertType::cases());
    }

    private function route(TelegramAlertType $type): ?TelegramAlertRoute
    {
        return TelegramAlertRoute::where('alert_type', $type)->where('environment', Environment::ALL)->first();
    }

    private function activeName(?int $channelId): ?string
    {
        return $channelId === null ? null : TelegramConfig::active()->whereKey($channelId)->value('name');
    }
}
