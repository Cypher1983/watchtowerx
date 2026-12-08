<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\AlertSound;
use App\Models\AlertSoundEvent;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * How each kind of event sounds: on or off, which sound (none = its built-in
 * tone, never a deleted sound) and volume. Authorizes through AlertSoundPolicy.
 */
class AlertSoundEventsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage', AlertSound::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'events' => ['required', 'array', 'max:'.count(AlertSoundEvent::KEYS)],
            'events.*.event_key' => ['required', 'string', 'distinct', Rule::in(AlertSoundEvent::KEYS)],
            'events.*.is_enabled' => ['required', 'boolean'],
            'events.*.alert_sound_id' => ['nullable', 'integer', Rule::exists('alert_sounds', 'id')->whereNull('deleted_at')],
            'events.*.volume' => ['required', 'integer', 'between:0,'.AlertSoundEvent::MAX_VOLUME],
        ];
    }

    /**
     * The validated events, typed as the service takes them.
     *
     * @return list<array{event_key: string, is_enabled: bool, alert_sound_id: ?int, volume: int}>
     */
    public function events(): array
    {
        return array_values(array_map(fn (array $event) => [
            'event_key' => (string) $event['event_key'],
            'is_enabled' => (bool) $event['is_enabled'],
            'alert_sound_id' => isset($event['alert_sound_id']) ? (int) $event['alert_sound_id'] : null,
            'volume' => (int) $event['volume'],
        ], $this->validated('events')));
    }
}
