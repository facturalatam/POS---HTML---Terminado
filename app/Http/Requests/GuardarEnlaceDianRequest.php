<?php

namespace App\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;

class GuardarEnlaceDianRequest extends FormRequest
{
    protected $errorBag = 'enlaceDian';

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('enlace_dian'))) {
            $enlace = trim($this->input('enlace_dian'));

            $this->merge(['enlace_dian' => $enlace === '' ? null : $enlace]);
        }
    }

    public function rules(): array
    {
        // Sin la regla url: el enlace de la DIAN trae "|" en la query
        return [
            'enlace_dian' => ['bail', 'nullable', 'string', 'max:2000', 'starts_with:https://', $this->dominioDian()],
        ];
    }

    public function messages(): array
    {
        return [
            'enlace_dian.string' => 'Pegue el enlace completo que la DIAN envió al correo de la empresa.',
            'enlace_dian.max' => 'El enlace de la DIAN no puede tener más de :max caracteres.',
            'enlace_dian.starts_with' => 'Pegue el enlace completo que la DIAN envió al correo de la empresa: empieza por https:// y es de dian.gov.co.',
        ];
    }

    public function attributes(): array
    {
        return [
            'enlace_dian' => 'enlace de la DIAN',
        ];
    }

    private function dominioDian(): Closure
    {
        return function (string $atributo, mixed $valor, Closure $fallar) {
            // Sin \, @, espacios ni caracteres de control: así el host es el mismo para PHP y para el navegador del API
            $valido = is_string($valor)
                && ! preg_match('/[\\\\@\s\x00-\x1F\x7F]/', $valor)
                && preg_match('#^https://([a-z0-9-]+\.)*dian\.gov\.co(/|\?|$)#i', $valor);

            if (! $valido) {
                $fallar('Pegue el enlace completo que la DIAN envió al correo de la empresa: empieza por https:// y es de dian.gov.co.');
            }
        };
    }
}
