<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesIspCcEmails;
use App\Rules\PublicUrl;
use App\Rules\UniqueMonitoredUrl;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateMonitoredSiteRequest extends FormRequest
{
    use ValidatesIspCcEmails;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true; // Authorization is handled in the controller
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        // Get the monitored site ID from route
        $monitoredSite = $this->route('monitoredSite');
        $monitoredSiteId = is_object($monitoredSite) ? $monitoredSite->id : $monitoredSite;

        return [
            'name' => 'required|string|max:255',
            // Only URLs the server will actually fetch must be public; beacon-only systems
            // may legitimately use internal hostnames.
            'url' => ['required', 'url', new UniqueMonitoredUrl((int) $monitoredSiteId),
                Rule::when($this->boolean('http_checks_enabled', true), [new PublicUrl])],
            'isp_id' => 'required|exists:isps,id',
            ...$this->ispCcEmailRules(),
            'server_id' => 'nullable|exists:servers,id',
            'type' => 'nullable|string|in:Production,Staging,Development',
            'notes' => 'nullable|string|max:255',
            'is_active' => 'boolean',
            'verify_ssl' => 'boolean',
            'resolv_application_slug' => ['nullable', 'string', 'max:100', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'github_repository_id' => ['nullable', 'integer', Rule::exists('github_repositories', 'id')->whereNull('deleted_at')],
            'enable_beaconx_monitoring' => 'boolean',
            'http_checks_enabled' => 'boolean',
            'beacon_alerts_enabled' => 'boolean',
            'resource_alert_thresholds' => 'nullable|array|max:10',
            'resource_alert_thresholds.*' => 'integer|min:1|max:99',
            'db_type' => 'nullable|string|in:mysql,mariadb,pgsql,sqlsrv',
            'beacon_silence_threshold_minutes' => 'nullable|integer|min:1|max:60',
            'telegram_config_id' => 'nullable|exists:telegram_configs,id',
            'maintenance_starts_at' => 'nullable|date',
            'maintenance_ends_at' => 'nullable|date|after_or_equal:maintenance_starts_at',
            'maintenance_suppress_alerts' => 'boolean',
            'maintenance_suppress_status_flips' => 'boolean',
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'The site name is required.',
            'url.required' => 'The URL is required.',
            'url.url' => 'Please provide a valid URL.',
            'isp_id.required' => 'Please select an ISP.',
            'isp_id.exists' => 'The selected ISP is invalid.',
            ...$this->ispCcEmailMessages(),
            'type.in' => 'The environment type must be Production, Staging, or Development.',
            'notes.max' => 'Notes cannot exceed 255 characters.',
            'resolv_application_slug.regex' => 'The Resolv slug may only contain lowercase letters, numbers and single dashes.',
        ];
    }
}
