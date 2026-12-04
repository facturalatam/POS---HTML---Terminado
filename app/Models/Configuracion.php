<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Configuracion extends Model
{
    // Resolución de pruebas de habilitación de la DIAN
    public const VALORES_INICIALES = [
        'nit_emisor' => null,
        'prefijo' => 'SETP',
        'resolucion' => '18760000001',
        'siguiente_numero' => 990000001,
        'test_set_id' => null,
        'enviar_correo' => false,
    ];

    protected $table = 'configuraciones';

    protected $fillable = [
        'nit_emisor',
        'prefijo',
        'resolucion',
        'siguiente_numero',
        'test_set_id',
        'enviar_correo',
        'enlace_dian',
    ];

    protected $hidden = ['enlace_dian'];

    protected function casts(): array
    {
        return [
            'siguiente_numero' => 'integer',
            'enviar_correo' => 'boolean',
        ];
    }

    public static function actual(): self
    {
        return static::query()->orderBy('id')->firstOrCreate([], self::VALORES_INICIALES);
    }
}
