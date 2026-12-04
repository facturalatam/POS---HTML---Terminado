<?php

namespace App\Services;

use App\Models\Arqueo;
use App\Models\Caja;
use App\Models\MedioPago;
use App\Models\Usuario;
use App\Models\Venta;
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

    public function cerrar(Caja $caja): Caja
    {
        return DB::transaction(function () use ($caja) {
            // Bloquea la misma fila que la venta para no cerrar en medio de un cobro
            $caja = Caja::query()->lockForUpdate()->findOrFail($caja->id);

            if (! $caja->estaAbierta()) {
                throw ValidationException::withMessages([
                    'caja' => "La caja #{$caja->id} ya está cerrada desde el {$caja->cerrada_en->format('d/m/Y H:i')}.",
                ]);
            }

            $caja->update(['cerrada_en' => now()]);

            return $caja;
        });
    }

    public function resumen(Caja $caja): array
    {
        $ventas = $caja->ventas()->with(['cliente', 'medioPago'])->orderBy('id')->get();

        $porMedio = $ventas->groupBy('medio_pago_id');

        $total = 0;
        $efectivo = 0;
        $medios = [];

        $listado = MedioPago::query()
            ->where('activo', true)
            ->orWhereIn('id', $porMedio->keys())
            ->orderBy('orden')
            ->get();

        foreach ($listado as $medio) {
            $grupo = $porMedio->get($medio->id, collect());
            $centavos = $grupo->sum(fn (Venta $venta) => $this->centavos($venta->total));

            $total += $centavos;
            if ($medio->esEfectivo()) {
                $efectivo += $centavos;
            }

            $medios[] = [
                'nombre' => $medio->nombre,
                'cantidad' => $grupo->count(),
                'total' => $this->pesos($centavos),
            ];
        }

        return [
            'ventas' => $ventas,
            'medios' => $medios,
            'cantidad' => $ventas->count(),
            'total' => $this->pesos($total),
            'efectivo' => $this->pesos($efectivo),
            'efectivo_en_caja' => $this->pesos($this->centavos($caja->base_inicial) + $efectivo),
            'sin_aceptar' => $ventas->where('estado', '!=', Venta::ACEPTADA)->count(),
        ];
    }

    public function arquear(Caja $caja, Usuario $usuario, array $datos): Arqueo
    {
        $contado = $this->centavos($datos['efectivo_contado']);

        return DB::transaction(function () use ($caja, $usuario, $contado) {
            // Bloquea la caja para que una venta en curso quede contada completa o no contada
            $bloqueada = Caja::query()->whereNull('cerrada_en')->lockForUpdate()->find($caja->id);
            if (! $bloqueada) {
                throw ValidationException::withMessages([
                    'caja' => "La caja #{$caja->id} está cerrada: no se puede hacer el arqueo.",
                ]);
            }

            $ventasEfectivo = Venta::query()
                ->where('caja_id', $bloqueada->id)
                ->whereHas('medioPago', fn ($q) => $q->where('codigo_dian', MedioPago::EFECTIVO))
                ->pluck('total')
                ->sum(fn ($total) => $this->centavos($total));

            $esperado = $this->centavos($bloqueada->base_inicial) + $ventasEfectivo;

            return Arqueo::create([
                'caja_id' => $bloqueada->id,
                'usuario_id' => $usuario->id,
                'fecha' => now(),
                'ventas_efectivo' => $this->pesos($ventasEfectivo),
                'efectivo_esperado' => $this->pesos($esperado),
                'efectivo_contado' => $this->pesos($contado),
                'diferencia' => $this->pesos($contado - $esperado),
            ]);
        });
    }

    protected function centavos(mixed $valor): int
    {
        return (int) round(((float) $valor) * 100);
    }

    protected function pesos(int $centavos): string
    {
        return number_format($centavos / 100, 2, '.', '');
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
