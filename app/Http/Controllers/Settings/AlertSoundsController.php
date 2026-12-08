<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\AlertSoundRequest;
use App\Models\AlertSound;
use App\Services\AlertSoundService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Settings > Alert sounds: the library of sounds the Ops Board TV can play.
 */
class AlertSoundsController extends Controller
{
    public function __construct(
        private readonly AlertSoundService $sounds,
    ) {}

    public function index(): Response
    {
        $this->authorize('viewAny', AlertSound::class);

        return Inertia::render('Settings/AlertSounds/Index', [
            'sounds' => AlertSound::withTrashed()
                ->with('uploader:id,name')
                ->orderBy('name')
                ->get()
                ->map(fn (AlertSound $sound) => [
                    'id' => $sound->id,
                    'name' => $sound->name,
                    'mime_type' => $sound->mime_type,
                    'size_bytes' => $sound->size_bytes,
                    'uploaded_by' => $sound->uploader?->name,
                    'created_at' => $sound->created_at?->toIso8601String(),
                    'deleted_at' => $sound->deleted_at?->toIso8601String(),
                ]),
            'events' => $this->sounds->events(),
        ]);
    }

    public function store(AlertSoundRequest $request): RedirectResponse
    {
        $this->sounds->store($request->validated('name'), $request->file('file'), $request->user());

        return redirect()->back()->with('success', 'Sound added.');
    }

    public function update(AlertSoundRequest $request, AlertSound $alertSound): RedirectResponse
    {
        $this->sounds->update($alertSound, $request->validated('name'), $request->file('file'));

        return redirect()->back()->with('success', 'Sound updated.');
    }

    public function destroy(AlertSound $alertSound): RedirectResponse
    {
        $this->authorize('delete', $alertSound);

        $this->sounds->delete($alertSound);

        return redirect()->back()->with('success', 'Sound deleted. Events that used it play their built-in tone until you restore it.');
    }

    public function restore(AlertSound $alertSound): RedirectResponse
    {
        $this->authorize('restore', $alertSound);

        $this->sounds->restore($alertSound);

        return redirect()->back()->with('success', 'Sound restored.');
    }
}
