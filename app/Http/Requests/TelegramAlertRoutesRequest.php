<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\TelegramAlertType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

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
            'routes' => ['required', 'array', 'list', 'max:'.count(TelegramAlertType::cases())],
            'routes.*.alert_type' => ['required', 'distinct', Rule::enum(TelegramAlertType::class)],
            'routes.*.telegram_config_id' => ['present', 'nullable', 'integer', Rule::exists('telegram_configs', 'id')->where('is_active', true)],
            'routes.*.is_off' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['routes.*.telegram_config_id.exists' => 'Pick a channel that is active.'];
    }

    /**
     * @return list<array{alert_type: string, telegram_config_id: ?int, is_off: bool}>
     */
    public function choices(): array
    {
        return array_map(fn (array $route): array => [
            'alert_type' => (string) $route['alert_type'],
            'telegram_config_id' => $route['telegram_config_id'] === null ? null : (int) $route['telegram_config_id'],
            'is_off' => (bool) $route['is_off'],
        ], $this->validated('routes'));
    }
}
