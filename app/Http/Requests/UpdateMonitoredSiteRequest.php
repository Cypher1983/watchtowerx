<?php

namespace App\Http\Requests;

use App\Models\MonitoredSystem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateMonitoredSiteRequest extends FormRequest
{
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
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        // Get the monitored site ID from route
        $monitoredSite = $this->route('monitoredSite');
        $monitoredSiteId = is_object($monitoredSite) ? $monitoredSite->id : $monitoredSite;

        return [
            'name' => 'required|string|max:255',
            'url' => ['required', 'url', Rule::unique('monitored_systems', 'url')->ignore($monitoredSiteId)],
            'isp_id' => 'required|exists:isps,id',
            'type' => 'nullable|string|in:Production,Staging,Development',
            'notes' => 'nullable|string|max:255',
            'is_active' => 'boolean',
            'verify_ssl' => 'boolean',
            'enable_cron_monitoring' => 'boolean',
            'enable_beaconx_monitoring' => 'boolean',
            'http_checks_enabled' => 'boolean',
            'beacon_alerts_enabled' => 'boolean',
            'resource_alert_thresholds'   => 'nullable|array|max:10',
            'resource_alert_thresholds.*' => 'integer|min:1|max:99',
            'db_type' => 'nullable|string|in:mysql,mariadb,pgsql,sqlsrv',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            $url = $this->input('url');
            if ($url && $this->resolvesToPrivateHost($url)) {
                $v->errors()->add('url', 'The URL must not point to a private or reserved IP address.');
            }
        });
    }

    private function resolvesToPrivateHost(string $url): bool
    {
        $host = parse_url($url, PHP_URL_HOST);
        if (!$host) {
            return true;
        }

        $ip = filter_var($host, FILTER_VALIDATE_IP) ? $host : @gethostbyname($host);

        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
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
            'url.unique' => 'This URL is already being monitored.',
            'isp_id.required' => 'Please select an ISP.',
            'isp_id.exists' => 'The selected ISP is invalid.',
            'type.in' => 'The environment type must be Production, Staging, or Development.',
            'notes.max' => 'Notes cannot exceed 255 characters.',
        ];
    }
}
