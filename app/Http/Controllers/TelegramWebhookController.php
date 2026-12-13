<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Jobs\HandleTelegramUpdateJob;
use App\Models\TelegramConfig;
use App\Services\TelegramWebhookService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Receives the updates Telegram sends a channel's bot. It only checks where
 * they come from and queues them: Telegram retries anything that is slow.
 */
class TelegramWebhookController extends Controller
{
    public const SECRET_HEADER = 'X-Telegram-Bot-Api-Secret-Token';

    public function __construct(
        private readonly TelegramWebhookService $webhooks,
    ) {}

    public function __invoke(Request $request, TelegramConfig $telegramConfig): JsonResponse
    {
        abort_unless($telegramConfig->is_active, 404);
        abort_unless($this->webhooks->isValidSecret($telegramConfig, $request->header(self::SECRET_HEADER)), 403);

        $update = $request->json()->all();

        if (is_int($update['update_id'] ?? null)) {
            HandleTelegramUpdateJob::dispatch($telegramConfig->name, $update);
        }

        return response()->json(['ok' => true]);
    }
}
