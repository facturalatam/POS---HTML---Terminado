<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MedioPago extends Model
{
    public const EFECTIVO = 10;

    protected $table = 'medios_pago';

    protected $fillable = [
        'codigo_dian',
        'nombre',
        'orden',
        'activo',
    ];

    protected function casts(): array
    {
        return [
            'codigo_dian' => 'integer',
            'activo' => 'boolean',
        ];
    }

    public function esEfectivo(): bool
    {
        return $this->codigo_dian === self::EFECTIVO;
    }
}
