<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class ReporteVentasRequest extends FormRequest
{
    protected $redirectRoute = 'reportes.index';

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'desde' => is_string($this->input('desde')) ? trim($this->input('desde')) : $this->input('desde'),
            'hasta' => is_string($this->input('hasta')) ? trim($this->input('hasta')) : $this->input('hasta'),
        ]);
    }

    public function rules(): array
    {
        return [
            'desde' => ['nullable', 'required_with:hasta', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'required_with:desde', 'date_format:Y-m-d', Rule::when(is_string($this->input('desde')), 'after_or_equal:desde')],
        ];
    }

    public function messages(): array
    {
        return [
            'desde.required_with' => 'Escriba la fecha inicial.',
            'desde.date_format' => 'La fecha inicial no es válida.',
            'hasta.required_with' => 'Escriba la fecha final.',
            'hasta.date_format' => 'La fecha final no es válida.',
            'hasta.after_or_equal' => 'La fecha final debe ser igual o posterior a la fecha inicial.',
        ];
    }

    public function attributes(): array
    {
        return [
            'desde' => 'fecha inicial',
            'hasta' => 'fecha final',
        ];
    }

    // Sin fechas, el reporte es del mes actual
    public function desde(): Carbon
    {
        return $this->filled('desde')
            ? Carbon::createFromFormat('Y-m-d', $this->input('desde'))->startOfDay()
            : now()->startOfMonth();
    }

    public function hasta(): Carbon
    {
        return $this->filled('hasta')
            ? Carbon::createFromFormat('Y-m-d', $this->input('hasta'))->endOfDay()
            : now()->endOfMonth();
    }
}
