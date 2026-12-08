<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AlertSound;
use App\Models\AlertSoundEvent;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * The Ops Board TV's alert sounds: the library of uploaded files on the
 * private disk, and how each kind of event sounds.
 */
class AlertSoundService
{
    public const DISK = 'local';

    private const DIRECTORY = 'alert-sounds';

    public function store(string $name, UploadedFile $file, User $uploader): AlertSound
    {
        $path = $this->putFile($file);

        try {
            return AlertSound::create([
                'name' => $name,
                'path' => $path,
                'mime_type' => (string) $file->getMimeType(),
                'size_bytes' => (int) $file->getSize(),
                'uploaded_by' => $uploader->id,
            ]);
        } catch (Throwable $e) {
            Storage::disk(self::DISK)->delete($path);

            throw $e;
        }
    }

    /**
     * Renames the sound and, given a file, replaces its file: the old one is
     * removed only once the row points at the new.
     */
    public function update(AlertSound $sound, string $name, ?UploadedFile $file): AlertSound
    {
        if ($file === null) {
            $sound->update(['name' => $name]);

            return $sound;
        }

        $oldPath = $sound->path;
        $path = $this->putFile($file);

        try {
            $sound->update([
                'name' => $name,
                'path' => $path,
                'mime_type' => (string) $file->getMimeType(),
                'size_bytes' => (int) $file->getSize(),
            ]);
        } catch (Throwable $e) {
            Storage::disk(self::DISK)->delete($path);

            throw $e;
        }

        Storage::disk(self::DISK)->delete($oldPath);

        return $sound;
    }

    /**
     * Soft-deletes the sound; its file stays, so restore() brings it back.
     * Events that chose it play their tone meanwhile.
     */
    public function delete(AlertSound $sound): void
    {
        $sound->delete();
    }

    public function restore(AlertSound $sound): void
    {
        $sound->restore();
    }

    /**
     * Every event's settings, in severity order.
     *
     * @return list<array{event_key: string, is_enabled: bool, alert_sound_id: ?int, volume: int}>
     */
    public function events(): array
    {
        $events = AlertSoundEvent::query()->get()->keyBy('event_key');

        return array_values(array_filter(array_map(
            fn (string $key) => ($event = $events->get($key)) === null ? null : [
                'event_key' => $event->event_key,
                'is_enabled' => $event->is_enabled,
                'alert_sound_id' => $event->alert_sound_id,
                'volume' => $event->volume,
            ],
            AlertSoundEvent::KEYS,
        )));
    }

    /**
     * Saves every event's settings together, or none of them.
     *
     * @param  list<array{event_key: string, is_enabled: bool, alert_sound_id: ?int, volume: int}>  $events
     */
    public function updateEvents(array $events): void
    {
        DB::transaction(function () use ($events) {
            foreach ($events as $event) {
                AlertSoundEvent::query()->where('event_key', $event['event_key'])->update([
                    'is_enabled' => $event['is_enabled'],
                    'alert_sound_id' => $event['alert_sound_id'],
                    'volume' => $event['volume'],
                ]);
            }
        });
    }

    /**
     * How each event sounds on the TV, by key: whether it does, how loud, and
     * the file to play (null = its built-in tone, also while the chosen sound
     * is deleted).
     *
     * @return array<string, array{enabled: bool, volume: int, url: ?string}>
     */
    public function forBoard(): array
    {
        return AlertSoundEvent::query()
            ->with('sound')
            ->get()
            ->mapWithKeys(fn (AlertSoundEvent $event) => [$event->event_key => [
                'enabled' => $event->is_enabled,
                'volume' => $event->volume,
                'url' => $event->sound === null ? null : route('alert-sounds.file', $event->sound),
            ]])
            ->all();
    }

    private function putFile(UploadedFile $file): string
    {
        return $file->store(self::DIRECTORY, self::DISK)
            ?: throw new RuntimeException('The sound file could not be saved.');
    }
}
