<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Arqueo extends Model
{
    public const FALTANTE = 'faltante';

    public const SOBRANTE = 'sobrante';

    public const CUADRADO = 'cuadrado';

    public const RESULTADOS = [
        self::FALTANTE => 'Faltante',
        self::SOBRANTE => 'Sobrante',
        self::CUADRADO => 'Cuadrado',
    ];

    protected $table = 'arqueos';

    protected $fillable = [
        'caja_id',
        'usuario_id',
        'fecha',
        'ventas_efectivo',
        'efectivo_esperado',
        'efectivo_contado',
        'diferencia',
    ];

    protected function casts(): array
    {
        return [
            'fecha' => 'datetime',
            'ventas_efectivo' => 'decimal:2',
            'efectivo_esperado' => 'decimal:2',
            'efectivo_contado' => 'decimal:2',
            'diferencia' => 'decimal:2',
        ];
    }

    public function caja(): BelongsTo
    {
        return $this->belongsTo(Caja::class);
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    public function resultado(): string
    {
        $centavos = (int) round(((float) $this->diferencia) * 100);

        return match (true) {
            $centavos < 0 => self::FALTANTE,
            $centavos > 0 => self::SOBRANTE,
            default => self::CUADRADO,
        };
    }

    public function textoResultado(): string
    {
        return self::RESULTADOS[$this->resultado()];
    }
}
