<?php

declare(strict_types=1);

use App\Enums\Permission;
use App\Models\AlertSound;
use App\Models\AlertSoundEvent;
use App\Models\User;
use App\Services\AlertSoundService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    Storage::fake(AlertSoundService::DISK);
    $this->manager = tap(User::factory()->create())->givePermissionTo(Permission::ManageAlertSounds->value);
    $this->mp3 = fn (int $kilobytes = 20) => UploadedFile::fake()->create('siren.mp3', $kilobytes, 'audio/mpeg');
});

it('keeps the sound library behind manage alert sounds', function () {
    $outsider = tap(User::factory()->create())->givePermissionTo(Permission::ViewSystemSettings->value);
    $sound = AlertSound::factory()->create();

    $this->actingAs($outsider)->get(route('settings.alert-sounds.index'))->assertForbidden();
    $this->actingAs($outsider)->post(route('settings.alert-sounds.store'), ['name' => 'Siren', 'file' => ($this->mp3)()])->assertForbidden();
    $this->actingAs($outsider)->put(route('settings.alert-sounds.update', $sound), ['name' => 'Renamed'])->assertForbidden();
    $this->actingAs($outsider)->delete(route('settings.alert-sounds.destroy', $sound))->assertForbidden();

    expect(AlertSound::count())->toBe(1)->and($sound->fresh()->name)->not->toBe('Renamed');
});

it('lists sounds, deleted ones too, with every event setting', function () {
    AlertSound::factory()->create(['name' => 'Siren']);
    AlertSound::factory()->create(['name' => 'Bell'])->delete();

    $this->actingAs($this->manager)->get(route('settings.alert-sounds.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Settings/AlertSounds/Index')
            ->where('sounds.0.name', 'Bell')
            ->whereNot('sounds.0.deleted_at', null)
            ->where('sounds.1.name', 'Siren')
            ->has('events', count(AlertSoundEvent::KEYS)));
});

it('adds a sound', function () {
    $this->actingAs($this->manager)->post(route('settings.alert-sounds.store'), ['name' => 'Siren', 'file' => ($this->mp3)()])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success');

    $sound = AlertSound::sole();
    expect($sound->name)->toBe('Siren')->and($sound->uploaded_by)->toBe($this->manager->id);
    Storage::disk(AlertSoundService::DISK)->assertExists($sound->path);
});

it('refuses sounds that are not audio, too large or unnamed', function (array $payload, string $field) {
    $payload = array_map(fn ($value) => $value instanceof Closure ? $value() : $value, $payload);

    $this->actingAs($this->manager)->post(route('settings.alert-sounds.store'), $payload)
        ->assertSessionHasErrors($field);

    expect(AlertSound::count())->toBe(0);
})->with([
    'not audio' => [['name' => 'Notes', 'file' => fn () => UploadedFile::fake()->create('notes.txt', 1, 'text/plain')], 'file'],
    'too large' => [['name' => 'Huge', 'file' => fn () => UploadedFile::fake()->create('huge.mp3', 1025, 'audio/mpeg')], 'file'],
    'no file' => [['name' => 'Nothing'], 'file'],
    'no name' => [['file' => fn () => UploadedFile::fake()->create('siren.mp3', 20, 'audio/mpeg')], 'name'],
]);

it('renames a sound without a new file, and replaces its file with one', function () {
    $this->actingAs($this->manager)->post(route('settings.alert-sounds.store'), ['name' => 'Siren', 'file' => ($this->mp3)()]);
    $sound = AlertSound::sole();
    $oldPath = $sound->path;

    $this->actingAs($this->manager)->put(route('settings.alert-sounds.update', $sound), ['name' => 'Loud siren'])
        ->assertSessionHasNoErrors();
    expect($sound->fresh()->name)->toBe('Loud siren')->and($sound->fresh()->path)->toBe($oldPath);

    $this->actingAs($this->manager)->put(route('settings.alert-sounds.update', $sound), ['name' => 'Loud siren', 'file' => ($this->mp3)(30)])
        ->assertSessionHasNoErrors();
    Storage::disk(AlertSoundService::DISK)->assertMissing($oldPath);
    Storage::disk(AlertSoundService::DISK)->assertExists($sound->fresh()->path);
});

it('deletes a sound and restores it', function () {
    $sound = AlertSound::factory()->create();

    $this->actingAs($this->manager)->delete(route('settings.alert-sounds.destroy', $sound))->assertSessionHas('success');
    expect($sound->fresh()->trashed())->toBeTrue();

    $this->actingAs($this->manager)->patch(route('settings.alert-sounds.restore', $sound))->assertSessionHas('success');
    expect($sound->fresh()->trashed())->toBeFalse();
});

it('serves a sound file to Ops Board watchers and sound managers only', function () {
    $this->actingAs($this->manager)->post(route('settings.alert-sounds.store'), ['name' => 'Siren', 'file' => ($this->mp3)()]);
    $sound = AlertSound::sole();
    $watcher = tap(User::factory()->create())->givePermissionTo(Permission::ViewOpsBoard->value);
    $outsider = User::factory()->create();

    $this->actingAs($watcher)->get(route('alert-sounds.file', $sound))
        ->assertOk()
        ->assertHeader('Content-Type', 'audio/mpeg');
    $this->actingAs($this->manager)->get(route('alert-sounds.file', $sound))->assertOk();
    $this->actingAs($outsider)->get(route('alert-sounds.file', $sound))->assertForbidden();
});

it('serves no file for a deleted sound', function () {
    $this->actingAs($this->manager)->post(route('settings.alert-sounds.store'), ['name' => 'Siren', 'file' => ($this->mp3)()]);
    $sound = AlertSound::sole();
    $sound->delete();

    $this->actingAs($this->manager)->get(route('alert-sounds.file', $sound))->assertNotFound();
});

it('saves how each event sounds', function () {
    $sound = AlertSound::factory()->create();

    $this->actingAs($this->manager)->put(route('settings.alert-sounds.events.update'), ['events' => [
        ['event_key' => 'outage', 'is_enabled' => true, 'alert_sound_id' => $sound->id, 'volume' => 80],
        ['event_key' => 'merge', 'is_enabled' => false, 'alert_sound_id' => null, 'volume' => 100],
    ]])->assertSessionHasNoErrors()->assertSessionHas('success');

    $events = AlertSoundEvent::query()->get()->keyBy('event_key');
    expect($events['outage']->alert_sound_id)->toBe($sound->id)
        ->and($events['outage']->volume)->toBe(80)
        ->and($events['merge']->is_enabled)->toBeFalse()
        ->and($events['deploy']->is_enabled)->toBeTrue();
});

it('refuses event settings with an unknown event, a deleted sound or a bad volume', function (array $event, string $field) {
    $deleted = AlertSound::factory()->create();
    $deleted->delete();
    $event = array_map(fn ($value) => $value === 'DELETED' ? $deleted->id : $value, $event);

    $this->actingAs($this->manager)->put(route('settings.alert-sounds.events.update'), ['events' => [$event]])
        ->assertSessionHasErrors($field);
})->with([
    'unknown event' => [['event_key' => 'lunch', 'is_enabled' => true, 'alert_sound_id' => null, 'volume' => 50], 'events.0.event_key'],
    'deleted sound' => [['event_key' => 'outage', 'is_enabled' => true, 'alert_sound_id' => 'DELETED', 'volume' => 50], 'events.0.alert_sound_id'],
    'too loud' => [['event_key' => 'outage', 'is_enabled' => true, 'alert_sound_id' => null, 'volume' => 101], 'events.0.volume'],
]);

it('flips the master switch for sound managers only', function () {
    $outsider = User::factory()->create();

    $this->actingAs($outsider)->patch(route('settings.alert-sounds.switch'))->assertForbidden();
    expect(is_feature_enabled('ops_board_sounds'))->toBeTrue();

    $this->actingAs($this->manager)->patch(route('settings.alert-sounds.switch'))->assertSessionHas('success', 'Ops Board sounds off.');
    expect(is_feature_enabled('ops_board_sounds'))->toBeFalse();
});

it('keeps event settings behind manage alert sounds', function () {
    $outsider = User::factory()->create();

    $this->actingAs($outsider)->put(route('settings.alert-sounds.events.update'), ['events' => [
        ['event_key' => 'outage', 'is_enabled' => false, 'alert_sound_id' => null, 'volume' => 100],
    ]])->assertForbidden();

    expect(AlertSoundEvent::query()->where('event_key', 'outage')->value('is_enabled'))->toBeTrue();
});
