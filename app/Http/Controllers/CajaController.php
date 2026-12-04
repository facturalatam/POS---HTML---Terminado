<?php

namespace App\Http\Controllers;

use App\Http\Requests\AbrirCajaRequest;
use App\Models\Caja;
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
}
