<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Subscribes the signed-in user to the daily digest email, or unsubscribes them.
 */
class ProfileDailyDigestController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'daily_digest' => ['required', 'boolean'],
        ]);

        $request->user()->update(['daily_digest' => $validated['daily_digest']]);

        return back()->with('success', $validated['daily_digest'] ? 'You will get the daily digest.' : 'You will no longer get the daily digest.');
    }
}
