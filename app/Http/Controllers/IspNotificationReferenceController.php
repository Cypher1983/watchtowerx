<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Isp;
use App\Models\IspNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Notes the ISP's own reference (its ticket number) on an outage email, from
 * the ISP page's Outage emails tab. The recovery reply quotes it.
 */
class IspNotificationReferenceController extends Controller
{
    private const MAX_REFERENCE_LENGTH = 100;

    public function __invoke(Request $request, Isp $isp, IspNotification $notification): RedirectResponse
    {
        $this->authorize('update', $isp);
        abort_unless($notification->isp_id === $isp->id, 404);

        $validated = $request->validate([
            'reference' => ['nullable', 'string', 'max:'.self::MAX_REFERENCE_LENGTH],
        ]);

        $notification->update(['reference' => filled($validated['reference'] ?? null) ? trim($validated['reference']) : null]);

        return back()->with('success', 'ISP reference saved.');
    }
}
