<?php

declare(strict_types=1);

use App\Enums\Permission;
use App\Models\AlertSound;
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
