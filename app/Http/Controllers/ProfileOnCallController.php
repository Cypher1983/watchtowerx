<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Puts the signed-in user on call, or takes them off: people on call are paged
 * when an outage goes unacknowledged.
 */
class ProfileOnCallController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'on_call' => ['required', 'boolean'],
        ]);

        $request->user()->update(['on_call' => $validated['on_call']]);

        return back()->with('success', $validated['on_call'] ? 'You are on call.' : 'You are off call.');
    }
}
