<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Caja extends Model
{
    protected $table = 'cajas';

    protected $fillable = [
        'usuario_id',
        'base_inicial',
        'abierta_en',
        'cerrada_en',
    ];

    protected function casts(): array
    {
        return [
            'base_inicial' => 'decimal:2',
            'abierta_en' => 'datetime',
            'cerrada_en' => 'datetime',
        ];
    }

    public function cajero(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    public function ventas(): HasMany
    {
        return $this->hasMany(Venta::class);
    }

    public function arqueos(): HasMany
    {
        return $this->hasMany(Arqueo::class);
    }

    public function estaAbierta(): bool
    {
        return $this->cerrada_en === null;
    }

    public function accesiblePara(Usuario $usuario): bool
    {
        return $usuario->esAdmin() || (int) $this->usuario_id === (int) $usuario->id;
    }

    public function scopeAbiertas(Builder $query): Builder
    {
        return $query->whereNull('cerrada_en');
    }
}
