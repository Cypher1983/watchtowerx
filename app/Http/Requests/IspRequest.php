<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Isp;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Creating or updating an ISP. Authorizes through IspPolicy before validating,
 * so a user without access gets a 403 rather than validation errors.
 */
class IspRequest extends FormRequest
{
    public function authorize(): bool
    {
        $isp = $this->isp();

        return $isp === null
            ? $this->user()->can('create', Isp::class)
            : $this->user()->can('update', $isp);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => 'required|string|max:255',
            'code' => ['required', 'string', 'max:10', Rule::unique('isps', 'code')->ignore($this->isp()?->id)],
            'country_id' => 'nullable|exists:countries,id',
            'website' => 'nullable|url|max:255',
            'info_email' => 'nullable|email|max:255',
            'info_phone' => 'nullable|string|max:50',
            'sales_email' => 'nullable|email|max:255',
            'sales_phone' => 'nullable|string|max:50',
            'support_email' => 'nullable|email|max:255',
            'support_phone' => 'nullable|string|max:50',
            'notes' => 'nullable|string|max:1000',
            'is_active' => 'boolean',
        ];
    }

    /** The ISP being updated, or null when one is being created. */
    public function isp(): ?Isp
    {
        $isp = $this->route('isp');

        if ($isp === null || $isp instanceof Isp) {
            return $isp;
        }

        return Isp::findOrFail($isp);
    }
}
