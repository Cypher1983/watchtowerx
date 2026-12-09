<?php

declare(strict_types=1);

use App\Models\AlertSound;
use App\Models\AlertSoundEvent;
use App\Models\User;
use App\Services\AlertSoundService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake(AlertSoundService::DISK);
    $this->service = app(AlertSoundService::class);
    $this->user = User::factory()->create();
});

it('stores an uploaded sound on the private disk', function () {
    $sound = $this->service->store('Siren', UploadedFile::fake()->create('siren.mp3', 20, 'audio/mpeg'), $this->user);

    Storage::disk(AlertSoundService::DISK)->assertExists($sound->path);
    expect($sound->name)->toBe('Siren')
        ->and($sound->path)->toStartWith('alert-sounds/')
        ->and($sound->uploaded_by)->toBe($this->user->id)
        ->and($sound->size_bytes)->toBeGreaterThan(0);
});

it('renames a sound and keeps its file', function () {
    $sound = $this->service->store('Siren', UploadedFile::fake()->create('siren.mp3', 20, 'audio/mpeg'), $this->user);
    $path = $sound->path;

    $this->service->update($sound, 'Loud siren', null);

    expect($sound->fresh()->name)->toBe('Loud siren')->and($sound->fresh()->path)->toBe($path);
    Storage::disk(AlertSoundService::DISK)->assertExists($path);
});

it('replaces a sound file and removes the old one', function () {
    $sound = $this->service->store('Siren', UploadedFile::fake()->create('siren.mp3', 20, 'audio/mpeg'), $this->user);
    $oldPath = $sound->path;

    $this->service->update($sound, 'Siren', UploadedFile::fake()->create('siren2.wav', 30, 'audio/wav'));

    Storage::disk(AlertSoundService::DISK)->assertMissing($oldPath);
    Storage::disk(AlertSoundService::DISK)->assertExists($sound->fresh()->path);
});

it('keeps the file of a deleted sound so it can be restored', function () {
    $sound = $this->service->store('Siren', UploadedFile::fake()->create('siren.mp3', 20, 'audio/mpeg'), $this->user);

    $this->service->delete($sound);
    expect($sound->fresh()->trashed())->toBeTrue();
    Storage::disk(AlertSoundService::DISK)->assertExists($sound->path);

    $this->service->restore($sound);
    expect($sound->fresh()->trashed())->toBeFalse();
});

it('lists and saves every event setting in severity order', function () {
    $sound = AlertSound::factory()->create();
    $events = $this->service->events();

    expect(array_column($events, 'event_key'))->toBe(AlertSoundEvent::KEYS);

    $events[0] = ['event_key' => 'outage', 'is_enabled' => true, 'alert_sound_id' => $sound->id, 'volume' => 80];
    $merge = array_search('merge', AlertSoundEvent::KEYS, true);
    $events[$merge] = ['event_key' => 'merge', 'is_enabled' => false, 'alert_sound_id' => null, 'volume' => 100];
    $this->service->updateEvents($events);

    expect($this->service->events()[0])->toBe(['event_key' => 'outage', 'is_enabled' => true, 'alert_sound_id' => $sound->id, 'volume' => 80])
        ->and($this->service->events()[$merge]['is_enabled'])->toBeFalse();
});
