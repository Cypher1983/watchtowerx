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
    /** Most addresses one ISP's outage email may copy. */
    private const MAX_CC_EMAILS = 10;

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
            'cc_emails' => 'nullable|array|max:'.self::MAX_CC_EMAILS,
            'cc_emails.*' => 'email|max:255|distinct:ignore_case',
            'outage_cc_contact_ids' => 'sometimes|nullable|array|max:'.self::MAX_CC_EMAILS,
            'outage_cc_contact_ids.*' => 'integer|distinct|exists:alert_contacts,id',
            'outage_email_policy' => ['sometimes', Rule::in(Isp::EMAIL_POLICIES)],
            'outage_email_after_minutes' => 'sometimes|nullable|integer|min:1|max:'.Isp::MAX_EMAIL_AFTER_MINUTES,
            'notes' => 'nullable|string|max:1000',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'cc_emails.max' => 'No more than '.self::MAX_CC_EMAILS.' CC addresses.',
            'cc_emails.*.email' => '":input" is not a valid email address.',
            'cc_emails.*.distinct' => '":input" is listed more than once.',
            'outage_cc_contact_ids.max' => 'No more than '.self::MAX_CC_EMAILS.' of our contacts.',
            'outage_cc_contact_ids.*.exists' => 'One of the contacts no longer exists.',
        ];
    }

    /**
     * The form sends CC addresses as one comma-, semicolon- or newline-separated
     * string; validate them as a list.
     */
    protected function prepareForValidation(): void
    {
        $cc = $this->input('cc_emails');

        if (is_string($cc)) {
            $cc = preg_split('/[\s,;]+/', $cc, -1, PREG_SPLIT_NO_EMPTY);
        }

        if (is_array($cc)) {
            $this->merge(['cc_emails' => $cc === [] ? null : array_values($cc)]);
        }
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
