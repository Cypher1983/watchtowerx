<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\TelegramUpdateHandler;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * One update from Telegram, handled off the webhook request so Telegram gets
 * its answer at once.
 */
class HandleTelegramUpdateJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    /** TelegramService already retries; a second attempt could answer twice. */
    public int $tries = 1;

    public int $timeout = 60;

    /**
     * @param  array<string, mixed>  $update
     */
    public function __construct(
        public readonly string $configName,
        public readonly array $update,
    ) {}

    public function handle(TelegramUpdateHandler $handler): void
    {
        $handler->handle($this->configName, $this->update);
    }
}
