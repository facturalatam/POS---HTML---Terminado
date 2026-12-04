<?php

namespace App\Http\Controllers;

use App\Http\Requests\ConsultarFacturasProveedorRequest;
use App\Models\Configuracion;
use App\Services\ApiDianService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class FacturaProveedorController extends Controller
{
    public function index(Request $request, ApiDianService $api): View
    {
        $desde = $this->fecha($request->query('desde')) ?? now()->startOfMonth();
        $hasta = $this->fecha($request->query('hasta')) ?? now()->startOfDay();

        $consulta = $request->query('consulta');
        $consulta = is_string($consulta) && preg_match('/^[A-Za-z0-9._-]{1,100}$/', $consulta) ? $consulta : null;

        return view('facturas-proveedores.index', [
            'desde' => $desde,
            'hasta' => $hasta,
            'consulta' => $consulta,
            'resultado' => $consulta ? $api->consultarTrabajo($consulta) : null,
            'faltaEnlace' => blank(Configuracion::actual()->enlace_dian),
            'consultasConfiguradas' => $api->consultasConfiguradas(),
        ]);
    }

    public function consultar(ConsultarFacturasProveedorRequest $request, ApiDianService $api): RedirectResponse
    {
        $desde = $request->validated('fecha_desde');
        $hasta = $request->validated('fecha_hasta');

        $inicio = $api->consultarRecibidas((string) Configuracion::actual()->enlace_dian, $desde, $hasta);

        if (! $inicio['ok']) {
            return redirect()->route('facturas-proveedores.index', ['desde' => $desde, 'hasta' => $hasta])
                ->withInput()
                ->withErrors(['consulta' => $inicio['mensaje']]);
        }

        return redirect()->route('facturas-proveedores.index', [
            'consulta' => $inicio['consulta'],
            'desde' => $desde,
            'hasta' => $hasta,
        ]);
    }

    private function fecha(mixed $valor): ?Carbon
    {
        if (! is_string($valor) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor)) {
            return null;
        }

        $fecha = Carbon::createFromFormat('!Y-m-d', $valor);

        return $fecha && $fecha->format('Y-m-d') === $valor ? $fecha : null;
    }
}
