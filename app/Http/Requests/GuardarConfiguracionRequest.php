<?php

namespace App\Http\Requests;

use App\Models\Venta;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class GuardarConfiguracionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'nit_emisor' => $this->filled('nit_emisor') ? trim((string) $this->input('nit_emisor')) : null,
            'prefijo' => strtoupper(trim((string) $this->input('prefijo'))),
            'resolucion' => trim((string) $this->input('resolucion')),
            'test_set_id' => $this->filled('test_set_id') ? trim((string) $this->input('test_set_id')) : null,
        ]);
    }

    public function rules(): array
    {
        return [
            'nit_emisor' => ['nullable', 'string', 'max:20', 'regex:/^\d+$/'],
            'prefijo' => ['required', 'string', 'max:10', 'regex:/^[A-Z0-9]+$/'],
            'resolucion' => ['required', 'string', 'max:30'],
            'siguiente_numero' => ['required', 'integer', 'min:1', 'max:999999999999', $this->numeroSinUsar()],
            'test_set_id' => ['nullable', 'string', 'max:100'],
            'enviar_correo' => ['required', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'nit_emisor.max' => 'El NIT no puede tener más de :max dígitos.',
            'nit_emisor.regex' => 'Escriba el NIT solo con números, sin puntos ni dígito de verificación.',
            'prefijo.required' => 'Escriba el prefijo de la resolución.',
            'prefijo.max' => 'El prefijo no puede tener más de :max caracteres.',
            'prefijo.regex' => 'El prefijo solo puede tener letras y números.',
            'resolucion.required' => 'Escriba el número de la resolución.',
            'resolucion.max' => 'El número de resolución no puede tener más de :max caracteres.',
            'siguiente_numero.required' => 'Escriba el siguiente número.',
            'siguiente_numero.integer' => 'El siguiente número debe ser un número entero.',
            'siguiente_numero.min' => 'El siguiente número debe ser mayor que cero.',
            'siguiente_numero.max' => 'El siguiente número es demasiado alto.',
            'test_set_id.max' => 'El TestSetId no puede tener más de :max caracteres.',
            'enviar_correo.required' => 'Indique si se envía el correo al cliente.',
            'enviar_correo.boolean' => 'El valor de envío de correo no es válido.',
        ];
    }

    public function attributes(): array
    {
        return [
            'nit_emisor' => 'NIT del emisor',
            'prefijo' => 'prefijo',
            'resolucion' => 'número de resolución',
            'siguiente_numero' => 'siguiente número',
            'test_set_id' => 'TestSetId',
            'enviar_correo' => 'enviar correo al cliente',
        ];
    }

    // El siguiente número debe ser mayor que el último usado con ese prefijo
    private function numeroSinUsar(): Closure
    {
        return function (string $atributo, mixed $valor, Closure $fallar) {
            $prefijo = (string) $this->input('prefijo');
            $ultimo = Venta::query()->where('prefijo', $prefijo)->max('numero');

            if ($ultimo !== null && (int) $valor <= (int) $ultimo) {
                $fallar("El número {$valor} ya fue usado con el prefijo {$prefijo}: el siguiente debe ser mayor que {$ultimo}.");
            }
        };
    }
}
