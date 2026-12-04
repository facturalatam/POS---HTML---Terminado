<?php

namespace App\Http\Requests;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\FormRequest;

class CerrarCajaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->route('caja')->accesiblePara($this->user());
    }

    protected function failedAuthorization(): void
    {
        throw new AuthorizationException('Solo el cajero de la caja o un administrador puede cerrarla.');
    }

    public function rules(): array
    {
        return [];
    }

    public function messages(): array
    {
        return [];
    }

    public function attributes(): array
    {
        return [];
    }
}
