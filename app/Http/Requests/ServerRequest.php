<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Server;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Creating or updating a server. Authorizes through ServerPolicy before validating.
 */
class ServerRequest extends FormRequest
{
    private const SHORT_TEXT = 'nullable|string|max:255';

    private const VERSION_TEXT = 'nullable|string|max:100';

    private const LONG_TEXT = 'nullable|string|max:2000';

    private const MAX_IP_ADDRESSES = 10;

    public function authorize(): bool
    {
        $server = $this->existingServer();

        return $server === null
            ? $this->user()->can('create', Server::class)
            : $this->user()->can('update', $server);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // Identity & access
            'name' => ['required', 'string', 'max:255', Rule::unique('servers', 'name')->ignore($this->existingServer()?->id)],
            'hostname' => self::SHORT_TEXT,
            'ip_addresses' => 'nullable|array|max:'.self::MAX_IP_ADDRESSES,
            'ip_addresses.*' => 'ip',
            'env_type' => 'nullable|string|in:Production,Staging,Development',
            'is_active' => 'boolean',
            'notes' => self::LONG_TEXT,

            // Hosting
            'isp_id' => 'nullable|exists:isps,id',
            'location' => self::SHORT_TEXT,
            'plan_reference' => self::SHORT_TEXT,
            'monthly_cost' => 'nullable|numeric|min:0|max:99999999',

            // Specs
            'cpu_cores' => 'nullable|integer|min:1|max:4096',
            'ram_gb' => 'nullable|integer|min:1|max:1048576',
            'disk_gb' => 'nullable|integer|min:1|max:10000000',
            'os' => self::VERSION_TEXT,
            'os_version' => self::VERSION_TEXT,

            // Tech stack
            'web_server' => self::VERSION_TEXT,
            'php_version' => self::VERSION_TEXT,
            'database' => self::VERSION_TEXT,
            'tech_notes' => self::LONG_TEXT,

            // Ownership & lifecycle
            'owner' => self::SHORT_TEXT,
            'owner_contact' => self::SHORT_TEXT,
            'purchased_at' => 'nullable|date',
            'renewal_at' => 'nullable|date',
            'end_of_life_at' => 'nullable|date',
        ];
    }

    /**
     * Each address is checked on its own (ip_addresses.0, .1, ...): name the
     * bad value instead of "The ip_addresses.0 field".
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'ip_addresses.max' => 'No more than '.self::MAX_IP_ADDRESSES.' IP addresses.',
            'ip_addresses.*.ip' => '":input" is not a valid IP address.',
        ];
    }

    /** The server being updated, or null when one is being created. */
    public function existingServer(): ?Server
    {
        $server = $this->route('server');

        return $server instanceof Server ? $server : null;
    }
}
