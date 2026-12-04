<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class IngresarRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string'],
        ];
    }

    public function messages(): array
    {
        return [
            'email.required' => 'Escriba su correo.',
            'email.email' => 'Escriba un correo válido.',
            'email.max' => 'El correo no puede tener más de :max caracteres.',
            'password.required' => 'Escriba su contraseña.',
        ];
    }

    public function attributes(): array
    {
        return [
            'email' => 'correo',
            'password' => 'contraseña',
        ];
    }
}
