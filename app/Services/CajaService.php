<?php

namespace App\Services;

use App\Models\Caja;
use App\Models\Usuario;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CajaService
{
    public function abrir(Usuario $cajero, array $datos): Caja
    {
        $base = (int) round(((float) $datos['base_inicial']) * 100);

        try {
            return DB::transaction(function () use ($cajero, $base) {
                // Bloquea al usuario para que dos aperturas a la vez no creen dos cajas
                Usuario::query()->lockForUpdate()->findOrFail($cajero->id);

                $abierta = $cajero->cajaAbierta()->first();
                if ($abierta) {
                    throw $this->yaAbierta($abierta);
                }

                return Caja::create([
                    'usuario_id' => $cajero->id,
                    'base_inicial' => number_format($base / 100, 2, '.', ''),
                    'abierta_en' => now(),
                    'cerrada_en' => null,
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            throw $this->yaAbierta($cajero->cajaAbierta()->first());
        }
    }

    protected function yaAbierta(?Caja $caja): ValidationException
    {
        return ValidationException::withMessages([
            'caja' => $caja
                ? "Ya tiene una caja abierta: la caja #{$caja->id} desde el {$caja->abierta_en->format('d/m/Y H:i')}."
                : 'Ya tiene una caja abierta.',
        ]);
    }
}
