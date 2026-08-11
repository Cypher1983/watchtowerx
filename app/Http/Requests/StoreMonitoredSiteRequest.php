<?php

namespace App\Http\Requests;

use App\Models\MonitoredSystem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreMonitoredSiteRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => 'required|string|max:255',
            'url' => 'required|url|unique:monitored_systems,url',
            'isp_id' => 'required|exists:isps,id',
            'type' => 'nullable|string|in:Production,Staging,Development',
            'notes' => 'nullable|string|max:255',
            'is_active' => 'boolean',
            'resource_alert_thresholds'   => 'nullable|array|max:10',
            'resource_alert_thresholds.*' => 'integer|min:1|max:99',
            'beacon_silence_threshold_minutes' => 'nullable|integer|min:1|max:60',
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
