<?php

namespace App\Services;

use App\Models\Configuracion;
use App\Support\Formato;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ReporteVentasService
{
    public const REPORTES = [
        'dia' => 'Ventas por día',
        'producto' => 'Ventas por producto',
        'medio-pago' => 'Ventas por medio de pago',
    ];

    public function porDia(CarbonInterface $desde, CarbonInterface $hasta): array
    {
        $filas = $this->rango(DB::table('ventas'), $desde, $hasta)
            ->selectRaw('DATE(ventas.fecha) as dia, COUNT(*) as ventas, SUM(ventas.subtotal) as subtotal, SUM(ventas.iva) as iva, SUM(ventas.total) as total')
            ->groupByRaw('DATE(ventas.fecha)')
            ->orderBy('dia')
            ->get()
            ->map(fn ($fila) => $this->fila($fila, ['dia' => Carbon::parse($fila->dia), 'ventas' => (int) $fila->ventas]));

        return $this->conTotales($filas, 'ventas');
    }

    public function porProducto(CarbonInterface $desde, CarbonInterface $hasta): array
    {
        $filas = $this->rango(DB::table('venta_detalles')->join('ventas', 'ventas.id', '=', 'venta_detalles.venta_id'), $desde, $hasta)
            ->selectRaw('venta_detalles.codigo, MAX(venta_detalles.descripcion) as descripcion, SUM(venta_detalles.cantidad) as cantidad, SUM(venta_detalles.base) as subtotal, SUM(venta_detalles.iva) as iva, SUM(venta_detalles.total) as total')
            ->groupBy('venta_detalles.codigo')
            ->orderByDesc('total')
            ->orderBy('venta_detalles.codigo')
            ->get()
            ->map(fn ($fila) => $this->fila($fila, [
                'codigo' => $fila->codigo,
                'descripcion' => $fila->descripcion,
                'cantidad' => (int) $fila->cantidad,
            ]));

        return $this->conTotales($filas, 'cantidad');
    }

    public function porMedioPago(CarbonInterface $desde, CarbonInterface $hasta): array
    {
        $filas = $this->rango(DB::table('ventas')->join('medios_pago', 'medios_pago.id', '=', 'ventas.medio_pago_id'), $desde, $hasta)
            ->selectRaw('medios_pago.nombre as medio_pago, COUNT(*) as ventas, SUM(ventas.subtotal) as subtotal, SUM(ventas.iva) as iva, SUM(ventas.total) as total')
            ->groupBy('medios_pago.id', 'medios_pago.nombre', 'medios_pago.orden')
            ->orderBy('medios_pago.orden')
            ->get()
            ->map(fn ($fila) => $this->fila($fila, ['medio_pago' => $fila->medio_pago, 'ventas' => (int) $fila->ventas]));

        return $this->conTotales($filas, 'ventas');
    }

    // Filas del archivo CSV: cabecera, encabezados, datos y total
    public function csv(string $reporte, CarbonInterface $desde, CarbonInterface $hasta): array
    {
        [$encabezados, $datos, $total] = match ($reporte) {
            'dia' => $this->csvPorDia($desde, $hasta),
            'producto' => $this->csvPorProducto($desde, $hasta),
            'medio-pago' => $this->csvPorMedioPago($desde, $hasta),
            default => throw new InvalidArgumentException("Reporte desconocido: {$reporte}"),
        };

        return [
            ['Facturalatam POS'],
            ['NIT', Configuracion::actual()->nit_emisor ?: 'Sin configurar'],
            [self::REPORTES[$reporte]],
            ['Desde', $desde->format('d/m/Y'), 'Hasta', $hasta->format('d/m/Y')],
            ['Generado', now()->format('d/m/Y H:i')],
            [],
            $encabezados,
            ...$datos,
            $total,
        ];
    }

    private function csvPorDia(CarbonInterface $desde, CarbonInterface $hasta): array
    {
        $reporte = $this->porDia($desde, $hasta);

        return [
            ['FECHA', 'VENTAS', 'SUBTOTAL', 'IVA', 'TOTAL'],
            $reporte['filas']->map(fn ($f) => [$f->dia->format('d/m/Y'), $f->ventas, ...$this->montosCsv($f)])->all(),
            ['TOTAL', $reporte['totales']['ventas'], ...$this->montosCsv((object) $reporte['totales'])],
        ];
    }

    private function csvPorProducto(CarbonInterface $desde, CarbonInterface $hasta): array
    {
        $reporte = $this->porProducto($desde, $hasta);

        return [
            ['CÓDIGO', 'PRODUCTO', 'CANTIDAD', 'SUBTOTAL', 'IVA', 'TOTAL'],
            $reporte['filas']->map(fn ($f) => [$f->codigo, $f->descripcion, $f->cantidad, ...$this->montosCsv($f)])->all(),
            ['TOTAL', '', $reporte['totales']['cantidad'], ...$this->montosCsv((object) $reporte['totales'])],
        ];
    }

    private function csvPorMedioPago(CarbonInterface $desde, CarbonInterface $hasta): array
    {
        $reporte = $this->porMedioPago($desde, $hasta);

        return [
            ['MEDIO DE PAGO', 'VENTAS', 'SUBTOTAL', 'IVA', 'TOTAL'],
            $reporte['filas']->map(fn ($f) => [$f->medio_pago, $f->ventas, ...$this->montosCsv($f)])->all(),
            ['TOTAL', $reporte['totales']['ventas'], ...$this->montosCsv((object) $reporte['totales'])],
        ];
    }

    private function montosCsv(object $fila): array
    {
        return [Formato::numero($fila->subtotal), Formato::numero($fila->iva), Formato::numero($fila->total)];
    }

    // Todas las ventas del rango, sin importar el estado en la DIAN
    private function rango(Builder $consulta, CarbonInterface $desde, CarbonInterface $hasta): Builder
    {
        return $consulta->whereBetween('ventas.fecha', [
            $desde->copy()->startOfDay()->format('Y-m-d H:i:s'),
            $hasta->copy()->endOfDay()->format('Y-m-d H:i:s'),
        ]);
    }

    private function fila(object $fila, array $datos): object
    {
        return (object) ($datos + [
            'subtotal' => $this->pesos($this->centavos($fila->subtotal)),
            'iva' => $this->pesos($this->centavos($fila->iva)),
            'total' => $this->pesos($this->centavos($fila->total)),
        ]);
    }

    // Totales sumados en centavos enteros
    private function conTotales(Collection $filas, string $conteo): array
    {
        $totales = [$conteo => 0, 'subtotal' => 0, 'iva' => 0, 'total' => 0];

        foreach ($filas as $fila) {
            $totales[$conteo] += $fila->{$conteo};
            $totales['subtotal'] += $this->centavos($fila->subtotal);
            $totales['iva'] += $this->centavos($fila->iva);
            $totales['total'] += $this->centavos($fila->total);
        }

        foreach (['subtotal', 'iva', 'total'] as $campo) {
            $totales[$campo] = $this->pesos($totales[$campo]);
        }

        return ['filas' => $filas->values(), 'totales' => $totales];
    }

    private function centavos(mixed $valor): int
    {
        return (int) round(((float) $valor) * 100);
    }

    private function pesos(int $centavos): string
    {
        return number_format($centavos / 100, 2, '.', '');
    }
}
