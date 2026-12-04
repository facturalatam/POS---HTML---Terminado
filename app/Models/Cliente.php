<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Cliente extends Model
{
    protected $table = 'clientes';

    protected $fillable = [
        'etiqueta',
        'nombre',
        'numero_identificacion',
        'dv',
        'telefono',
        'direccion',
        'email',
        'registro_mercantil',
        'tipo_documento_identificacion_id',
        'tipo_organizacion_id',
        'tipo_responsabilidad_id',
        'municipio_id',
        'tipo_regimen_id',
    ];

    protected function casts(): array
    {
        return [
            'dv' => 'integer',
            'tipo_documento_identificacion_id' => 'integer',
            'tipo_organizacion_id' => 'integer',
            'tipo_responsabilidad_id' => 'integer',
            'municipio_id' => 'integer',
            'tipo_regimen_id' => 'integer',
        ];
    }

    public function ventas(): HasMany
    {
        return $this->hasMany(Venta::class);
    }

    // Bloque "customer" de la factura; los *_id son de las tablas del API
    public function datosApi(): array
    {
        $datos = [
            'identification_number' => ctype_digit($this->numero_identificacion)
                ? (int) $this->numero_identificacion
                : $this->numero_identificacion,
        ];

        if ($this->dv !== null) {
            $datos['dv'] = $this->dv;
        }

        return $datos + [
            'name' => $this->nombre,
            'phone' => $this->telefono,
            'address' => $this->direccion,
            'email' => $this->email,
            'merchant_registration' => $this->registro_mercantil,
            'type_document_identification_id' => $this->tipo_documento_identificacion_id,
            'type_organization_id' => $this->tipo_organizacion_id,
            'type_liability_id' => $this->tipo_responsabilidad_id,
            'municipality_id' => $this->municipio_id,
            'type_regime_id' => $this->tipo_regimen_id,
        ];
    }
}
