<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RegistrarVentaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'cliente_id' => ['required', 'integer', Rule::exists('clientes', 'id')],
            'medio_pago_id' => ['required', 'integer', Rule::exists('medios_pago', 'id')->where('activo', true)],
            'recibido' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.producto_id' => ['required', 'integer', Rule::exists('productos', 'id')->where('activo', true)],
            'items.*.cantidad' => ['required', 'integer', 'min:1', 'max:9999'],
        ];
    }

    public function messages(): array
    {
        return [
            'cliente_id.required' => 'Elija el cliente.',
            'cliente_id.integer' => 'El cliente no es válido.',
            'cliente_id.exists' => 'El cliente elegido no existe.',
            'medio_pago_id.required' => 'Elija el medio de pago.',
            'medio_pago_id.integer' => 'El medio de pago no es válido.',
            'medio_pago_id.exists' => 'El medio de pago elegido no está disponible.',
            'recibido.numeric' => 'El monto recibido debe ser un número.',
            'recibido.min' => 'El monto recibido no puede ser negativo.',
            'recibido.max' => 'El monto recibido es demasiado alto.',
            'items.required' => 'Agregue al menos un producto al pedido.',
            'items.array' => 'El pedido no es válido.',
            'items.min' => 'Agregue al menos un producto al pedido.',
            'items.max' => 'El pedido no puede tener más de :max productos.',
            'items.*.producto_id.required' => 'Falta el producto en una línea del pedido.',
            'items.*.producto_id.integer' => 'Un producto del pedido no es válido.',
            'items.*.producto_id.exists' => 'Uno de los productos del pedido ya no está disponible.',
            'items.*.cantidad.required' => 'Falta la cantidad en una línea del pedido.',
            'items.*.cantidad.integer' => 'La cantidad debe ser un número entero.',
            'items.*.cantidad.min' => 'La cantidad debe ser al menos 1.',
            'items.*.cantidad.max' => 'La cantidad no puede ser mayor que :max.',
        ];
    }

    public function attributes(): array
    {
        return [
            'cliente_id' => 'cliente',
            'medio_pago_id' => 'medio de pago',
            'recibido' => 'monto recibido',
            'items' => 'productos',
            'items.*.producto_id' => 'producto',
            'items.*.cantidad' => 'cantidad',
        ];
    }
}
