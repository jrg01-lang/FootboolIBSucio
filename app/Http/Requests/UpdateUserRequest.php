<?php

// [SISTEMA]

namespace App\Http\Requests;

use App\Models\Role;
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
        return true;
    }

    /**
     * Normalize incoming payload aliases to database column names.
     */
    protected function prepareForValidation(): void
    {
        $merged = [];

        if ($this->has('name') && ! $this->has('first_name')) {
            $merged['first_name'] = $this->input('name');
        }

        if ($this->has('firstname') && ! $this->has('first_name')) {
            $merged['first_name'] = $this->input('firstname');
        }

        if ($this->has('lastname') && ! $this->has('last_name')) {
            $merged['last_name'] = $this->input('lastname');
        }

        $firstName = $merged['first_name'] ?? $this->input('first_name');
        if (is_string($firstName)) {
            $merged['first_name'] = mb_strtoupper(trim($firstName), 'UTF-8');
        }

        $lastName = $merged['last_name'] ?? $this->input('last_name');
        if (is_string($lastName)) {
            $merged['last_name'] = mb_strtoupper(trim($lastName), 'UTF-8');
        }

        if ($this->has('email') && is_string($this->input('email'))) {
            $merged['email'] = mb_strtolower(trim($this->input('email')), 'UTF-8');
        }

        if ($this->has('role') && ! $this->has('role_id')) {
            $roleId = Role::where('name', $this->input('role'))->value('id');
            $merged['role_id'] = $roleId ?? 0;
        }

        if ($merged !== []) {
            $this->merge($merged);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $routeUser = $this->route('user');
        $userId = $routeUser instanceof User ? $routeUser->id : null;

        return [
            'first_name' => ['sometimes', 'required', 'string', 'max:100'],
            'last_name' => ['sometimes', 'required', 'string', 'max:100'],
            'dni' => ['sometimes', 'required', 'string', 'max:20', Rule::unique('users', 'dni')->ignore($userId)],
            'email' => ['sometimes', 'required', 'string', 'email', 'max:100', Rule::unique('users', 'email')->ignore($userId)],
            'phone' => ['sometimes', 'nullable', 'string', 'max:20'],
            'password' => ['sometimes', 'required', 'string', 'min:8'],
            'role_id' => ['sometimes', 'required', 'integer', 'exists:roles,id'],
        ];
    }
}
