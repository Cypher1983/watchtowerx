<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\TelegramLinkService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Links and unlinks the signed-in user's own Telegram account.
 */
class ProfileTelegramController extends Controller
{
    public function __construct(
        private readonly TelegramLinkService $links,
    ) {}

    /**
     * A one-time t.me link: pressing Start in Telegram finishes the linking.
     */
    public function store(Request $request): JsonResponse
    {
        $url = $this->links->startUrl($request->user());

        if ($url === null) {
            return response()->json(['error' => 'No Telegram bot is listening yet. Ask an admin to connect a channel\'s webhook in Settings › Telegram.'], 422);
        }

        return response()->json(['url' => $url]);
    }

    public function destroy(Request $request): RedirectResponse
    {
        $this->links->unlink($request->user());

        return back()->with('success', 'Telegram unlinked.');
    }
}
