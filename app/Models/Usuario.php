<?php

namespace App\Models;

use Database\Factories\UsuarioFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;

class Usuario extends Authenticatable
{
    /** @use HasFactory<UsuarioFactory> */
    use HasFactory;

    public const ROL_ADMIN = 'admin';

    public const ROL_CAJERO = 'cajero';

    protected $table = 'usuarios';

    protected $fillable = [
        'nombre',
        'email',
        'password',
        'rol',
        'activo',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'activo' => 'boolean',
        ];
    }

    public function ventas(): HasMany
    {
        return $this->hasMany(Venta::class);
    }

    public function cajas(): HasMany
    {
        return $this->hasMany(Caja::class);
    }

    public function cajaAbierta(): HasOne
    {
        return $this->hasOne(Caja::class)->whereNull('cerrada_en');
    }

    public function esAdmin(): bool
    {
        return $this->rol === self::ROL_ADMIN;
    }

    public function nombreRol(): string
    {
        return $this->esAdmin() ? 'Administrador' : 'Cajero';
    }

    public function iniciales(): string
    {
        $partes = preg_split('/\s+/', trim($this->nombre)) ?: [];

        return mb_strtoupper(collect($partes)->take(2)->map(fn ($p) => mb_substr($p, 0, 1))->implode(''));
    }
}
