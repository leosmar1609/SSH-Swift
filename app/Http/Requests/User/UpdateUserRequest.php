<?php

namespace App\Http\Requests\User;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth()->check() && auth()->user()->is_admin;
    }

    public function rules(): array
    {
        $userId = $this->route('user')->id;

        return [
            'name'     => ['required', 'string', 'max:100'],
            'email'    => ['required', 'email', Rule::unique('users', 'email')->ignore($userId)],
            'password' => ['nullable', 'string', 'min:8', 'confirmed'],
            'is_admin' => ['boolean'],
            'profile'  => ['nullable', 'string', \Illuminate\Validation\Rule::in(array_keys(config('profiles')))],
            'is_client'             => ['sometimes', 'boolean'],
            'client_crms'           => ['nullable', 'required_if:is_client,1', 'string', 'max:255'],
            'client_environments'   => ['nullable', 'array'],
            'client_environments.*' => ['integer'],
        ];
    }

    public function messages(): array
    {
        return [
            'client_crms.required_if' => 'Informe o CRM do cliente.',
            'email.unique'       => 'Este e-mail já está em uso.',
            'password.min'       => 'A senha deve ter no mínimo 8 caracteres.',
            'password.confirmed' => 'A confirmação de senha não confere.',
        ];
    }
}
