<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        // Get the user ID from route and resolve the model
        $userId = $this->route('user');
        if (is_numeric($userId)) {
            $userModel = User::find($userId);
        } else {
            $userModel = $userId; // Already resolved by route model binding
        }

        return $this->user()->can('update', $userModel);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        // Get the user ID from route
        $user = $this->route('user');
        $userId = is_object($user) ? $user->id : $user;

        return [
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users,email,'.$userId,
            'password' => 'nullable|string|min:8|confirmed',
            'roles' => 'array',
            'roles.*' => 'string|exists:roles,name',
            // Editing your own account here must not bypass the current-password
            // check that the profile page enforces for login changes.
            'current_password' => [
                Rule::requiredIf(fn (): bool => $this->changesOwnLogin((int) $userId)),
                'nullable',
                'current_password',
            ],
        ];
    }

    private function changesOwnLogin(int $userId): bool
    {
        if ($userId !== $this->user()->id) {
            return false;
        }

        return $this->input('email') !== $this->user()->email || filled($this->input('password'));
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'The user name is required.',
            'email.required' => 'The email address is required.',
            'email.email' => 'Please provide a valid email address.',
            'email.unique' => 'This email address is already taken.',
            'password.min' => 'The password must be at least 8 characters.',
            'password.confirmed' => 'The password confirmation does not match.',
            'roles.*.exists' => 'One or more selected roles are invalid.',
        ];
    }
}
