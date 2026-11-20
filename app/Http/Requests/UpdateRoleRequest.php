<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Role;
use Illuminate\Foundation\Http\FormRequest;

class UpdateRoleRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $role = $this->route('role');
        if (is_numeric($role)) {
            $role = Role::findOrFail($role);
        }
        return $this->user()->can('update', $role);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $role = $this->route('role');
        if (is_numeric($role)) {
            $role = Role::findOrFail($role);
        }
        $roleId = $role->id;

        $rules = [
            'permissions' => 'array',
            'permissions.*' => 'string|exists:permissions,name',
        ];

        // Don't allow updating admin role name
        if (!$role->isAdmin()) {
            $rules['name'] = 'required|string|max:255|unique:roles,name,' . $roleId . '|regex:/^[a-z0-9\-_]+$/';
        }

        return $rules;
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'The role name is required.',
            'name.unique' => 'This role name is already taken.',
            'name.regex' => 'The role name may only contain lowercase letters, numbers, hyphens, and underscores.',
            'permissions.*.exists' => 'One or more selected permissions are invalid.',
        ];
    }

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        $role = $this->route('role');
        if (is_numeric($role)) {
            $role = Role::findOrFail($role);
        }
        
        // Only prepare name if it's not the admin role and name is provided
        if (!$role->isAdmin() && $this->has('name')) {
            $this->merge([
                'name' => strtolower(str_replace(' ', '-', (string) $this->input('name'))),
            ]);
        }
    }
}