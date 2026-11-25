<?php

namespace App\Http\Requests;

use App\Models\User;
use App\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->route('user');

        return $user instanceof User
            && ($this->user()?->can('update', $user) ?? false);
    }

    public function rules(): array
    {
        $user = $this->route('user');
        $rules = [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'nickname' => [
                'sometimes',
                'required',
                'string',
                'max:50',
                Rule::unique('users', 'nickname')->ignore($user),
            ],
            'avatar' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];

        if ($this->user()?->role === UserRole::Admin) {
            $rules['email'] = [
                'sometimes',
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($user),
            ];
        }

        return $rules;
    }
}
