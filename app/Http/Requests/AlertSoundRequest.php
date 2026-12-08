<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\AlertSound;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\File;

/**
 * Adding a sound to the library, or renaming it and optionally replacing its
 * file. Authorizes through AlertSoundPolicy before validating.
 */
class AlertSoundRequest extends FormRequest
{
    /** Formats every browser plays. */
    private const TYPES = ['mp3', 'wav', 'ogg'];

    private const MAX_KILOBYTES = 1024;

    private const MAX_NAME = 100;

    public function authorize(): bool
    {
        $sound = $this->route('alertSound');

        return $sound instanceof AlertSound
            ? $this->user()->can('update', $sound)
            : $this->user()->can('create', AlertSound::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $updating = $this->route('alertSound') instanceof AlertSound;

        return [
            'name' => ['required', 'string', 'max:'.self::MAX_NAME],
            'file' => [$updating ? 'nullable' : 'required', File::types(self::TYPES)->max(self::MAX_KILOBYTES)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.mimes' => 'The sound must be an mp3, wav or ogg file.',
            'file.max' => 'The sound must be 1 MB or smaller.',
        ];
    }
}
