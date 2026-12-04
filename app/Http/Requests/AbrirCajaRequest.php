<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AbrirCajaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'base_inicial' => trim((string) $this->input('base_inicial')),
        ]);
    }

    public function rules(): array
    {
        return [
            'base_inicial' => ['required', 'numeric', 'min:0', 'max:999999999999'],
        ];
    }

    public function messages(): array
    {
        return [
            'base_inicial.required' => 'Escriba la base inicial de la caja.',
            'base_inicial.numeric' => 'La base inicial debe ser un número.',
            'base_inicial.min' => 'La base inicial no puede ser negativa.',
            'base_inicial.max' => 'La base inicial es demasiado alta.',
        ];
    }

    public function attributes(): array
    {
        return [
            'base_inicial' => 'base inicial',
        ];
    }
}
