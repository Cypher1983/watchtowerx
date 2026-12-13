<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Services\Resolv\OpsBoardService;
use App\Services\Resolv\ResolvTicketActionService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * A change to a Resolv ticket from the Ops Board: its status, its priority,
 * or assigning it to the signed-in user ("me") or to nobody (null). Nobody
 * else can be named: Resolv acts as the user whose email WatchTowerX sends.
 */
class ResolvTicketActionRequest extends FormRequest
{
    public const ASSIGN_TO_ME = 'me';

    public function authorize(): bool
    {
        return $this->user()->can('manage-resolv-tickets');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => ['sometimes', 'string', Rule::in(ResolvTicketActionService::STATUSES)],
            'priority' => ['sometimes', 'string', Rule::in(OpsBoardService::PRIORITY_FILTERS)],
            'assignee' => ['sometimes', 'nullable', 'string', Rule::in([self::ASSIGN_TO_ME])],
        ];
    }

    /**
     * @return list<\Closure>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (! $this->hasAny(['status', 'priority', 'assignee'])) {
                    $validator->errors()->add('status', 'Choose a status, a priority or an assignee.');
                }
            },
        ];
    }

    /**
     * The validated change, typed as the service takes it: assign is true for
     * "me", false for nobody, absent when the assignee is left alone.
     *
     * @return array{status?: string, priority?: string, assign?: bool}
     */
    public function changes(): array
    {
        $validated = $this->validated();
        $changes = array_intersect_key($validated, array_flip(['status', 'priority']));

        if (array_key_exists('assignee', $validated)) {
            $changes['assign'] = $validated['assignee'] === self::ASSIGN_TO_ME;
        }

        return $changes;
    }
}
