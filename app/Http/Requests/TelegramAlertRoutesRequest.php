<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\TelegramAlertType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The Telegram channel choices changed on the Settings card: only those, so a
 * channel turned off since it was chosen does not block saving the others.
 */
class TelegramAlertRoutesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('update-system-settings');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'routes' => ['required', 'array', 'list', 'max:'.array_sum(array_map(fn (TelegramAlertType $type): int => count($type->environments()), TelegramAlertType::cases()))],
            'routes.*.alert_type' => ['required', Rule::enum(TelegramAlertType::class)],
            'routes.*.environment' => ['required', 'string'],
            'routes.*.telegram_config_id' => ['present', 'nullable', 'integer', Rule::exists('telegram_configs', 'id')->where('is_active', true)],
            'routes.*.is_off' => ['required', 'boolean'],
        ];
    }

    /**
     * The environment must be one the type can be routed by, and each pair sent once.
     *
     * @return list<\Closure>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $seen = [];

            foreach ($this->input('routes') as $index => $route) {
                $pair = "{$route['alert_type']}|{$route['environment']}";

                if (! in_array($route['environment'], TelegramAlertType::from($route['alert_type'])->environments(), true) || isset($seen[$pair])) {
                    $validator->errors()->add("routes.{$index}.environment", 'This environment cannot be chosen here.');
                }

                $seen[$pair] = true;
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['routes.*.telegram_config_id.exists' => 'Pick a channel that is active.'];
    }

    /**
     * @return list<array{alert_type: string, environment: string, telegram_config_id: ?int, is_off: bool}>
     */
    public function choices(): array
    {
        return array_map(fn (array $route): array => [
            'alert_type' => (string) $route['alert_type'],
            'environment' => (string) $route['environment'],
            'telegram_config_id' => $route['telegram_config_id'] === null ? null : (int) $route['telegram_config_id'],
            'is_off' => (bool) $route['is_off'],
        ], $this->validated('routes'));
    }
}
