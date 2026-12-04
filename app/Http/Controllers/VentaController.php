<?php

namespace App\Http\Controllers;

use App\Http\Requests\RegistrarVentaRequest;
use App\Models\Configuracion;
use App\Models\Venta;
use App\Services\VentaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class VentaController extends Controller
{
    public function index(Request $request): View
    {
        $estado = $request->query('estado');
        $estado = array_key_exists((string) $estado, Venta::ESTADOS) ? $estado : null;

        $ventas = Venta::query()
            ->with(['cliente', 'cajero', 'medioPago'])
            ->when($estado, fn ($q) => $q->where('estado', $estado))
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('ventas.index', [
            'ventas' => $ventas,
            'estado' => $estado,
            'estados' => Venta::ESTADOS,
        ]);
    }

    public function store(RegistrarVentaRequest $request, VentaService $servicio): JsonResponse
    {
        $venta = $servicio->registrar($request->user(), $request->validated());
        $configuracion = Configuracion::actual();

        return response()->json($this->resultado($venta) + [
            'siguiente' => $configuracion->prefijo.$configuracion->siguiente_numero,
        ], 201);
    }

    public function show(Venta $venta): View
    {
        $venta->load(['caja', 'cliente', 'cajero', 'medioPago', 'detalles']);

        return view('ventas.show', ['venta' => $venta]);
    }

    public function reenviar(Venta $venta, VentaService $servicio): RedirectResponse
    {
        $venta = $servicio->reenviar($venta);

        return redirect()
            ->route('ventas.show', $venta)
            ->with('estado', "Factura {$venta->numero_completo} reenviada: {$venta->textoEstado()}.");
    }

    public function consultarEstado(Request $request, Venta $venta, VentaService $servicio): JsonResponse|RedirectResponse
    {
        $venta = $servicio->consultarEstado($venta);

        if ($request->expectsJson()) {
            return response()->json($this->resultado($venta));
        }

        return redirect()
            ->route('ventas.show', $venta)
            ->with('estado', "Estado de la factura {$venta->numero_completo}: {$venta->textoEstado()}.");
    }

    private function resultado(Venta $venta): array
    {
        return [
            'id' => $venta->id,
            'numero' => $venta->numero_completo,
            'estado' => $venta->estado,
            'estado_texto' => $venta->textoEstado(),
            'cufe' => $venta->cufe,
            'qr' => $venta->qr,
            'url_pdf' => $venta->enlacePdf(),
            'url_xml' => $venta->enlaceXml(),
            'zip_key' => $venta->zip_key,
            'mensaje' => $venta->mensaje,
            'solicitud' => $venta->solicitud,
            'respuesta' => $venta->respuesta,
            'puede_reenviar' => $venta->puedeReenviarse(),
            'url' => route('ventas.show', $venta),
            'url_estado' => route('ventas.estado', $venta),
        ];
    }
}
