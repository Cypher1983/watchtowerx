<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\AlertContact;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Creating or updating a global alert contact. Authorizes through
 * AlertContactPolicy before validating.
 */
class AlertContactRequest extends FormRequest
{
    public function authorize(): bool
    {
        $contact = $this->route('alertContact');

        return $contact instanceof AlertContact
            ? $this->user()->can('update', $contact)
            : $this->user()->can('create', AlertContact::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'is_active' => 'boolean',
            'monitored_system_ids' => 'nullable|array',
            'monitored_system_ids.*' => 'exists:monitored_systems,id',
        ];
    }
}
