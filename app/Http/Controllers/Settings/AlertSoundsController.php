<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\AlertSoundEventsRequest;
use App\Http\Requests\AlertSoundRequest;
use App\Models\AlertSound;
use App\Services\AlertSoundService;
use App\Services\SystemServices\ConfigService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Settings > Alert sounds: the library of sounds the Ops Board TV can play.
 */
class AlertSoundsController extends Controller
{
    private const FILE_CACHE_SECONDS = 86400;

    private const SOUNDS_FLAG = 'ops_board_sounds';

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
                    'url' => $sound->trashed() ? null : route('alert-sounds.file', $sound),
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

    /**
     * The sound's file, for the Settings preview and the Ops Board TV. Files
     * never change in place (a new file gets a new path), so the browser
     * may keep them a day.
     */
    public function file(AlertSound $alertSound): StreamedResponse
    {
        $this->authorize('play', $alertSound);

        $disk = Storage::disk(AlertSoundService::DISK);
        abort_unless($disk->exists($alertSound->path), 404);

        return $disk->response($alertSound->path, null, [
            'Content-Type' => $alertSound->mime_type,
            'Cache-Control' => 'private, max-age='.self::FILE_CACHE_SECONDS,
        ]);
    }

    public function updateEvents(AlertSoundEventsRequest $request): RedirectResponse
    {
        $this->sounds->updateEvents($request->events());

        return redirect()->back()->with('success', 'Event sounds saved.');
    }

    /**
     * The master switch, here for those who manage sounds but not the rest of
     * Settings (General has the same switch).
     */
    public function toggleSounds(): RedirectResponse
    {
        $this->authorize('manage', AlertSound::class);

        ConfigService::toggle(self::SOUNDS_FLAG);

        return redirect()->back()->with('success', is_feature_enabled(self::SOUNDS_FLAG) ? 'Ops Board sounds on.' : 'Ops Board sounds off.');
    }

    public function restore(AlertSound $alertSound): RedirectResponse
    {
        $this->authorize('restore', $alertSound);

        $this->sounds->restore($alertSound);

        return redirect()->back()->with('success', 'Sound restored.');
    }
}
