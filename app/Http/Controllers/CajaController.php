<?php

namespace App\Http\Controllers;

use App\Http\Requests\AbrirCajaRequest;
use App\Http\Requests\ArquearCajaRequest;
use App\Http\Requests\CerrarCajaRequest;
use App\Models\Arqueo;
use App\Models\Caja;
use App\Models\Configuracion;
use App\Services\CajaService;
use App\Support\Formato;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CajaController extends Controller
{
    public function index(Request $request): View
    {
        $usuario = $request->user();

        $abierta = $usuario->cajaAbierta()
            ->withCount('ventas')
            ->withSum('ventas', 'total')
            ->first();

        $cajas = Caja::query()
            ->with('cajero')
            ->withCount('ventas')
            ->withSum('ventas', 'total')
            ->when(! $usuario->esAdmin(), fn ($q) => $q->where('usuario_id', $usuario->id))
            ->latest('id')
            ->paginate(20);

        return view('caja.index', [
            'abierta' => $abierta,
            'cajas' => $cajas,
        ]);
    }

    public function abrir(AbrirCajaRequest $request, CajaService $servicio): RedirectResponse
    {
        $caja = $servicio->abrir($request->user(), $request->validated());

        return redirect()
            ->route('pos')
            ->with('estado', "Caja #{$caja->id} abierta con base ".Formato::pesos($caja->base_inicial).'.');
    }

    public function show(Request $request, Caja $caja, CajaService $servicio): View
    {
        abort_unless($caja->accesiblePara($request->user()), 403, 'Solo puede ver sus propias cajas.');

        $caja->load('cajero');

        return view('caja.show', [
            'caja' => $caja,
            'resumen' => $servicio->resumen($caja),
            'nit' => Configuracion::actual()->nit_emisor,
        ]);
    }

    public function arqueos(Request $request, Caja $caja): View
    {
        abort_unless($caja->accesiblePara($request->user()), 403, 'Solo puede ver sus propias cajas.');

        $caja->load([
            'cajero',
            'arqueos' => fn ($q) => $q->with('usuario')->latest('fecha')->latest('id'),
        ])->loadCount('ventas');

        return view('caja.arqueos', [
            'caja' => $caja,
        ]);
    }

    public function arquear(ArquearCajaRequest $request, Caja $caja, CajaService $servicio): RedirectResponse
    {
        $arqueo = $servicio->arquear($caja, $request->user(), $request->validated());

        $diferencia = Formato::pesos(abs((float) $arqueo->diferencia));
        $resultado = match ($arqueo->resultado()) {
            Arqueo::FALTANTE => "faltante de {$diferencia}.",
            Arqueo::SOBRANTE => "sobrante de {$diferencia}.",
            default => 'caja cuadrada.',
        };

        return redirect()
            ->route('caja.arqueos', $caja)
            ->with('estado', 'Arqueo guardado: '.$resultado);
    }

    public function cerrar(CerrarCajaRequest $request, Caja $caja, CajaService $servicio): RedirectResponse
    {
        $caja = $servicio->cerrar($caja);

        return redirect()
            ->route('caja.show', $caja)
            ->with('estado', "Caja #{$caja->id} cerrada el {$caja->cerrada_en->format('d/m/Y H:i')}.");
    }
}
