<?php

namespace App\Services;

use App\Models\Caja;
use App\Models\Configuracion;
use App\Models\MedioPago;
use App\Models\Producto;
use App\Models\Usuario;
use App\Models\Venta;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class VentaService
{
    public const IVA = 19;

    public function __construct(protected ApiDianService $api)
    {
    }

    // Único punto donde se crean ventas
    public function registrar(Usuario $cajero, array $datos): Venta
    {
        $caja = $cajero->cajaAbierta()->first();
        if (! $caja) {
            throw $this->sinCaja();
        }

        $lineas = $this->calcularLineas($datos['items']);
        $subtotal = array_sum(array_column($lineas, 'base'));
        $iva = array_sum(array_column($lineas, 'iva'));
        $total = $subtotal + $iva;

        $medio = MedioPago::query()->where('activo', true)->findOrFail($datos['medio_pago_id']);

        if ($medio->esEfectivo()) {
            $recibido = (int) round(((float) ($datos['recibido'] ?? 0)) * 100);
            if ($recibido < $total) {
                throw ValidationException::withMessages([
                    'recibido' => 'El monto recibido es menor que el total de la venta.',
                ]);
            }
        } else {
            $recibido = $total;
        }

        // Crea la fila de configuración si aún no existe, antes de bloquearla
        Configuracion::actual();

        try {
            $venta = DB::transaction(function () use ($cajero, $caja, $datos, $medio, $lineas, $subtotal, $iva, $total, $recibido) {
                // La caja debe seguir abierta mientras se guarda la venta
                if (! Caja::query()->whereNull('cerrada_en')->lockForUpdate()->find($caja->id)) {
                    throw $this->sinCaja();
                }

                $configuracion = Configuracion::query()->orderBy('id')->lockForUpdate()->firstOrFail();
                $numero = $configuracion->siguiente_numero;
                $configuracion->increment('siguiente_numero');

                $venta = Venta::create([
                    'usuario_id' => $cajero->id,
                    'caja_id' => $caja->id,
                    'cliente_id' => $datos['cliente_id'],
                    'medio_pago_id' => $medio->id,
                    'prefijo' => $configuracion->prefijo,
                    'numero' => $numero,
                    'resolucion' => $configuracion->resolucion,
                    'fecha' => now(),
                    'subtotal' => $this->pesos($subtotal),
                    'iva' => $this->pesos($iva),
                    'total' => $this->pesos($total),
                    'recibido' => $this->pesos($recibido),
                    'cambio' => $this->pesos($recibido - $total),
                    'estado' => Venta::PENDIENTE,
                ]);

                $venta->detalles()->createMany(array_map(fn (array $l) => [
                    'producto_id' => $l['producto']->id,
                    'codigo' => $l['producto']->codigo,
                    'descripcion' => $l['producto']->nombre,
                    'cantidad' => $l['cantidad'],
                    'precio' => $this->pesos($l['precio']),
                    'porcentaje_iva' => self::IVA,
                    'base' => $this->pesos($l['base']),
                    'iva' => $this->pesos($l['iva']),
                    'total' => $this->pesos($l['base'] + $l['iva']),
                ], $lineas));

                $venta->solicitud = $this->armarFactura($venta, $configuracion);
                $venta->save();

                return $venta;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'items' => 'El consecutivo ya fue usado. Revise el siguiente número en Configuración e intente de nuevo.',
            ]);
        }

        return $this->enviar($venta);
    }

    public function reenviar(Venta $venta): Venta
    {
        // Bloquea la venta y la marca en envío para que dos reenvíos no salgan a la vez
        $venta = DB::transaction(function () use ($venta) {
            $venta = Venta::query()->lockForUpdate()->findOrFail($venta->id);

            if (! $venta->puedeReenviarse()) {
                throw ValidationException::withMessages([
                    'venta' => $venta->estado === Venta::PENDIENTE
                        ? "La factura {$venta->numero_completo} se está enviando a la DIAN. Espere la respuesta antes de reenviarla."
                        : "La factura {$venta->numero_completo} ya fue enviada a la DIAN y no se puede reenviar.",
                ]);
            }

            $venta->update(['estado' => Venta::PENDIENTE, 'enviada_en' => now()]);

            return $venta;
        });

        return $this->enviar($venta);
    }

    public function consultarEstado(Venta $venta): Venta
    {
        if (! $venta->puedeConsultarEstado()) {
            throw ValidationException::withMessages([
                'venta' => "La factura {$venta->numero_completo} no tiene ZipKey para consultar.",
            ]);
        }

        $this->tiempoLimite();
        $resultado = $this->api->consultarZip($venta->zip_key);

        // Si la consulta falla, la venta conserva el estado que tenía
        if ($resultado['estado'] === Venta::ERROR) {
            $venta->update(['mensaje' => $resultado['mensaje']]);

            return $venta;
        }

        $this->aplicarResultado($venta, $resultado, false);
        $venta->save();

        return $venta;
    }

    // Envía el JSON guardado en la venta: el reenvío usa el mismo número, fecha y hora
    protected function enviar(Venta $venta): Venta
    {
        $configuracion = Configuracion::actual();

        try {
            $this->tiempoLimite();
            $resultado = $this->api->enviarFactura($venta->solicitud, $configuracion->test_set_id);
        } catch (Throwable $e) {
            report($e);
            $resultado = [
                'estado' => Venta::ERROR,
                'mensaje' => 'Error inesperado al enviar la factura: '.$e->getMessage(),
                'respuesta' => null,
            ];
        }

        $this->aplicarResultado($venta, $resultado, true);
        $venta->enviada_en = now();
        $venta->save();
        $venta->increment('intentos');

        return $venta;
    }

    protected function aplicarResultado(Venta $venta, array $resultado, bool $esEnvio): void
    {
        $nit = Configuracion::actual()->nit_emisor;
        $pdf = $resultado['url_pdf'] ?? null;
        $xml = $resultado['url_xml'] ?? null;

        // Sin NIT del emisor se guarda solo el nombre del archivo; el enlace se arma al mostrarlo
        $venta->fill([
            'estado' => $resultado['estado'],
            'mensaje' => $resultado['mensaje'] ?? null,
            'respuesta' => $resultado['respuesta'] ?? null,
            'cufe' => $resultado['cufe'] ?? $venta->cufe,
            'qr' => $resultado['qr'] ?? $venta->qr,
            'url_pdf' => $this->api->urlDescarga($nit, $pdf) ?? $pdf ?? $venta->url_pdf,
            'url_xml' => $this->api->urlDescarga($nit, $xml) ?? $xml ?? $venta->url_xml,
            'zip_key' => $esEnvio ? ($resultado['zip_key'] ?? null) : ($resultado['zip_key'] ?? $venta->zip_key),
        ]);
    }

    // Precios sin IVA; IVA por línea redondeado a centavos. Todo en centavos enteros.
    protected function calcularLineas(array $items): array
    {
        $cantidades = [];
        foreach ($items as $item) {
            $id = (int) $item['producto_id'];
            $cantidades[$id] = ($cantidades[$id] ?? 0) + (int) $item['cantidad'];
        }

        $productos = Producto::query()
            ->where('activo', true)
            ->whereIn('id', array_keys($cantidades))
            ->get()
            ->keyBy('id');

        $lineas = [];
        foreach ($cantidades as $id => $cantidad) {
            $producto = $productos->get($id);
            if (! $producto) {
                throw ValidationException::withMessages([
                    'items' => 'Uno de los productos del pedido ya no está disponible.',
                ]);
            }

            $precio = (int) round(((float) $producto->precio) * 100);
            $base = $precio * $cantidad;

            $lineas[] = [
                'producto' => $producto,
                'cantidad' => $cantidad,
                'precio' => $precio,
                'base' => $base,
                'iva' => (int) round($base * self::IVA / 100),
            ];
        }

        return $lineas;
    }

    // JSON de la factura en el formato del API DIAN Enterprise
    protected function armarFactura(Venta $venta, Configuracion $configuracion): array
    {
        $venta->load(['cliente', 'medioPago', 'detalles']);

        return [
            'number' => $venta->numero,
            'type_document_id' => 1,
            'date' => $venta->fecha->format('Y-m-d'),
            'time' => $venta->fecha->format('H:i:s'),
            'resolution_number' => $venta->resolucion,
            'prefix' => $venta->prefijo,
            'notes' => 'Venta POS · Taller API DIAN',
            'sendmail' => $configuracion->enviar_correo,
            'customer' => $venta->cliente->datosApi(),
            'payment_form' => [
                'payment_form_id' => 1,
                'payment_method_id' => $venta->medioPago->codigo_dian,
                'payment_due_date' => $venta->fecha->format('Y-m-d'),
                'duration_measure' => '0',
            ],
            'legal_monetary_totals' => [
                'line_extension_amount' => $this->dos($venta->subtotal),
                'tax_exclusive_amount' => $this->dos($venta->subtotal),
                'tax_inclusive_amount' => $this->dos($venta->total),
                'allowance_total_amount' => '0.00',
                'charge_total_amount' => '0.00',
                'payable_amount' => $this->dos($venta->total),
            ],
            'tax_totals' => [[
                'tax_id' => 1,
                'tax_amount' => $this->dos($venta->iva),
                'percent' => $this->dos(self::IVA),
                'taxable_amount' => $this->dos($venta->subtotal),
            ]],
            'invoice_lines' => $venta->detalles->map(fn ($d) => [
                'unit_measure_id' => 70,
                'invoiced_quantity' => (string) $d->cantidad,
                'line_extension_amount' => $this->dos($d->base),
                'free_of_charge_indicator' => false,
                'tax_totals' => [[
                    'tax_id' => 1,
                    'tax_amount' => $this->dos($d->iva),
                    'taxable_amount' => $this->dos($d->base),
                    'percent' => $this->dos($d->porcentaje_iva),
                ]],
                'description' => $d->descripcion,
                'notes' => '',
                'code' => $d->codigo,
                'type_item_identification_id' => 4,
                'price_amount' => $this->dos($d->precio),
                'base_quantity' => '1',
            ])->values()->all(),
        ];
    }

    protected function sinCaja(): ValidationException
    {
        return ValidationException::withMessages([
            'caja' => 'No tiene una caja abierta. Abra la caja antes de vender.',
        ]);
    }

    // En Windows max_execution_time también cuenta la espera del API
    protected function tiempoLimite(): void
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit((int) config('services.apidian.timeout', 90) + 30);
        }
    }

    protected function pesos(int $centavos): string
    {
        return number_format($centavos / 100, 2, '.', '');
    }

    protected function dos(mixed $valor): string
    {
        return number_format((float) $valor, 2, '.', '');
    }
}
