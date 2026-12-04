<?php

namespace App\Http\Requests;

use App\Models\Configuracion;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ConsultarFacturasProveedorRequest extends FormRequest
{
    protected $redirectRoute = 'facturas-proveedores.index';

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'fecha_desde' => ['bail', 'required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'fecha_hasta' => ['bail', 'required', 'date_format:Y-m-d', 'before_or_equal:today'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                $errores = $validator->errors();
                if (! $errores->has('fecha_desde') && ! $errores->has('fecha_hasta') && $this->input('fecha_hasta') < $this->input('fecha_desde')) {
                    $errores->add('fecha_hasta', 'La fecha final debe ser igual o posterior a la fecha inicial.');
                }
            },
            function (Validator $validator) {
                if (blank(Configuracion::actual()->enlace_dian)) {
                    $validator->errors()->add('enlace', 'Falta el enlace de la DIAN: péguelo en Configuración (es el que la DIAN envía al correo de la empresa).');
                }
            },
        ];
    }

    public function messages(): array
    {
        return [
            'fecha_desde.required' => 'Elija la fecha inicial.',
            'fecha_desde.date_format' => 'La fecha inicial no es válida.',
            'fecha_desde.before_or_equal' => 'La fecha inicial no puede ser posterior a hoy.',
            'fecha_hasta.required' => 'Elija la fecha final.',
            'fecha_hasta.date_format' => 'La fecha final no es válida.',
            'fecha_hasta.before_or_equal' => 'La fecha final no puede ser posterior a hoy.',
        ];
    }

    public function attributes(): array
    {
        return [
            'fecha_desde' => 'fecha inicial',
            'fecha_hasta' => 'fecha final',
        ];
    }
}
