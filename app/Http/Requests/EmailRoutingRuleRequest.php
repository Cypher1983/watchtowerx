<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\EmailRoutingRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Creating or updating a mailbox routing rule with its field extractions.
 * Authorizes through EmailRoutingRulePolicy before validating.
 */
class EmailRoutingRuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        $rule = $this->route('rule');

        return $rule instanceof EmailRoutingRule
            ? $this->user()->can('update', $rule)
            : $this->user()->can('create', EmailRoutingRule::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = [
            'name' => 'required|string|max:255',
            'priority' => 'integer|min:0',
            'subject_contains' => 'nullable|string|max:500',
            'subject_regex' => 'nullable|string|max:500',
            'from_contains' => 'nullable|string|max:500',
            'from_regex' => 'nullable|string|max:500',
            'match_mode' => 'in:all,any',
            'telegram_config_id' => 'nullable|exists:telegram_configs,id',
            'header_text' => 'nullable|string|max:255',
            'message_template' => 'required|string',
            'stop_processing' => 'boolean',
            'is_active' => 'boolean',
            'disable_link_preview' => 'boolean',
            'field_extractions' => 'nullable|array',
            'field_extractions.*.field_name' => 'required|string|max:100',
            'field_extractions.*.source' => 'required|in:html_body,text_body,subject,from_email,headers',
            'field_extractions.*.extraction_type' => 'required|in:xpath,regex,css_selector,full_text,first_link',
            'field_extractions.*.pattern' => 'nullable|string',
            'field_extractions.*.attribute' => 'nullable|string|max:100',
            'field_extractions.*.max_length' => 'nullable|integer|min:1|max:65535',
            'field_extractions.*.fallback' => 'nullable|string|max:255',
            'field_extractions.*.priority' => 'integer|min:0',
        ];

        // Existing extractions are matched by id on update only.
        if ($this->route('rule') instanceof EmailRoutingRule) {
            $rules['field_extractions.*.id'] = 'nullable|integer';
        }

        return $rules;
    }
}
