<?php

declare(strict_types=1);

use App\Models\AlertSound;
use App\Models\AlertSoundEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('starts every event on, at full volume, with its built-in tone', function () {
    // Keys added later get their rows from later migrations, so not in KEYS order.
    $events = AlertSoundEvent::query()->get();

    expect($events->pluck('event_key')->all())->toEqualCanonicalizing(AlertSoundEvent::KEYS)
        ->and($events->every(fn (AlertSoundEvent $event) => $event->is_enabled
            && $event->volume === AlertSoundEvent::MAX_VOLUME
            && $event->alert_sound_id === null))->toBeTrue();
});

it('falls back to the tone while the chosen sound is deleted', function () {
    $sound = AlertSound::factory()->create();
    $event = AlertSoundEvent::query()->where('event_key', 'outage')->firstOrFail();
    $event->update(['alert_sound_id' => $sound->id]);

    expect($event->fresh()->sound?->id)->toBe($sound->id);

    $sound->delete();

    expect($event->fresh()->sound)->toBeNull()
        ->and($event->fresh()->alert_sound_id)->toBe($sound->id);
});
