<?php

declare(strict_types=1);

use App\Models\Config;
use App\Models\EmailMailbox;
use App\Models\MonitoredSystem;
use App\Models\TelegramConfig;
use App\Services\SystemServices\ConfigService;
use App\Services\SystemServices\TelegramConfigService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Three Telegram channels (user decision 2026-11-22):
 *   General Support — the support@consulteaze.com inbox
 *   Sasol           — the rasupport@consulteaze.com inbox ("RA Support" mailbox)
 *   Server          — every site and server alert
 *
 * Renames and (de)activates the existing channels, makes Server the monitoring
 * alerts channel, clears per-site channel overrides, switches the RA Support
 * mailbox on and the i-Technologies test mailbox off. Matches rows by their
 * current names, so on a database without them it changes nothing. No history is
 * touched.
 */
return new class extends Migration
{
    /** Current name => [new name, description, active, description before]. */
    private const CHANNELS = [
        'support' => ['General Support', 'Support emails from the support@consulteaze.com inbox', true, 'Primary support notifications'],
        'sasol' => ['Sasol', 'Emails from the rasupport@consulteaze.com inbox', true, 'Ticket handling notifications'],
        'Server & Site Monitoring' => ['Server', 'Site and server alerts', true, null],
    ];

    /** Channels that are no longer used. */
    private const RETIRED_CHANNELS = ['sanral', 'Watchtower Testing'];

    /** Mailbox name => active. */
    private const MAILBOXES = [
        'RA Support' => true,
        'i-Technologies' => false,
    ];

    private const MONITORING_CHANNEL = 'Server';

    public function up(): void
    {
        DB::transaction(function () {
            foreach (self::CHANNELS as $current => [$name, $description, $active]) {
                $channel = TelegramConfig::where('name', $current)->first();

                // Names compare case-insensitively (sasol = Sasol), so the row being
                // renamed does not count as taking the new name.
                if ($channel === null || TelegramConfig::where('name', $name)->whereKeyNot($channel->id)->exists()) {
                    continue;
                }

                $channel->update(['name' => $name, 'description' => $description, 'is_active' => $active]);
            }

            TelegramConfig::whereIn('name', self::RETIRED_CHANNELS)->update(['is_active' => false]);

            $monitoring = TelegramConfig::where('name', self::MONITORING_CHANNEL)->value('id');

            if ($monitoring !== null) {
                Config::getInstance()->update(['monitoring_telegram_config_id' => $monitoring]);

                // Every site and server alert goes to the Server channel.
                MonitoredSystem::withTrashed()->whereNotNull('telegram_config_id')->update(['telegram_config_id' => null]);
            }

            foreach (self::MAILBOXES as $name => $active) {
                EmailMailbox::where('name', $name)->update(['is_active' => $active]);
            }
        });

        TelegramConfigService::clearCache();
        ConfigService::clearCache();
    }

    /**
     * Restores the channel names, activation and mailbox switches. Per-site channel
     * overrides are not restored (on production only the Consulteaze site pointed
     * at another channel than Server).
     */
    public function down(): void
    {
        DB::transaction(function () {
            foreach (self::CHANNELS as $current => [$name, , , $descriptionBefore]) {
                TelegramConfig::where('name', $name)->update(['name' => $current, 'description' => $descriptionBefore]);
            }

            TelegramConfig::where('name', 'sasol')->update(['is_active' => false]);
            TelegramConfig::where('name', 'Watchtower Testing')->update(['is_active' => true]);

            Config::getInstance()->update(['monitoring_telegram_config_id' => null]);

            foreach (self::MAILBOXES as $name => $active) {
                EmailMailbox::where('name', $name)->update(['is_active' => ! $active]);
            }
        });

        TelegramConfigService::clearCache();
        ConfigService::clearCache();
    }
};
