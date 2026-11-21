<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\SystemServices\TelegramConfigService;
use Illuminate\Console\Command;

class MigrateTelegramConfigs extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'telegram:migrate-configs';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Migrate existing Telegram configurations from environment variables to database';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $this->info('Migrating Telegram configurations from environment variables...');

        $configs = [
            'support' => [
                'bot_token' => config('app.telegram_support_bot_token'),
                'chat_id' => config('app.telegram_support_chat_id'),
                'description' => 'Primary support notifications',
            ],
            'sanral' => [
                'bot_token' => config('app.telegram_sanral_bot_token'),
                'chat_id' => config('app.telegram_sanral_chat_id'),
                'description' => 'Email processing notifications',
            ],
            'sasol' => [
                'bot_token' => config('app.telegram_sasol_bot_token'),
                'chat_id' => config('app.telegram_sasol_chat_id'),
                'description' => 'Ticket handling notifications',
            ],
        ];

        $migrated = 0;
        $skipped = 0;

        foreach ($configs as $name => $config) {
            if (!empty($config['bot_token']) && !empty($config['chat_id'])) {
                try {
                    TelegramConfigService::create(array_merge($config, ['name' => $name]));
                    $this->info("✓ Migrated {$name} configuration");
                    $migrated++;
                } catch (\Exception $e) {
                    $this->error("✗ Failed to migrate {$name}: " . $e->getMessage());
                }
            } else {
                $this->warn("⚠ Skipped {$name} (missing token or chat ID)");
                $skipped++;
            }
        }

        $this->info("Migration complete: {$migrated} migrated, {$skipped} skipped");
        return Command::SUCCESS;
    }
}
