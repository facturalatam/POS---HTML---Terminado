<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ArquearCajaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->route('caja')->accesiblePara($this->user());
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('efectivo_contado'))) {
            $this->merge(['efectivo_contado' => trim($this->input('efectivo_contado'))]);
        }
    }

    public function rules(): array
    {
        return [
            'efectivo_contado' => ['bail', 'required', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999999'],
        ];
    }

    public function messages(): array
    {
        return [
            'efectivo_contado.required' => 'Escriba el efectivo contado.',
            'efectivo_contado.numeric' => 'El efectivo contado debe ser un número.',
            'efectivo_contado.decimal' => 'Escriba el efectivo contado sin puntos de miles y con máximo dos decimales.',
            'efectivo_contado.min' => 'El efectivo contado no puede ser negativo.',
            'efectivo_contado.max' => 'El efectivo contado es demasiado alto.',
        ];
    }

    public function attributes(): array
    {
        return [
            'efectivo_contado' => 'efectivo contado',
        ];
    }
}
