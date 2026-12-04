<?php

namespace App\Http\Controllers;

use App\Models\Categoria;
use App\Models\Cliente;
use App\Models\Configuracion;
use App\Models\MedioPago;
use App\Models\Producto;
use App\Services\VentaService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PosController extends Controller
{
    public function index(Request $request): View
    {
        $configuracion = Configuracion::actual();
        $caja = $request->user()->cajaAbierta()->first();

        $datos = [
            'categorias' => Categoria::query()->orderBy('orden')->orderBy('nombre')->pluck('nombre'),
            'productos' => Producto::query()
                ->with('categoria')
                ->where('activo', true)
                ->orderBy('id')
                ->get()
                ->map(fn (Producto $p) => [
                    'id' => $p->id,
                    'codigo' => $p->codigo,
                    'nombre' => $p->nombre,
                    'precio' => (float) $p->precio,
                    'cat' => $p->categoria->nombre,
                    'icono' => $p->icono,
                    'color' => $p->color,
                ]),
            'clientes' => Cliente::query()->orderBy('id')->get(['id', 'etiqueta']),
            'mediosPago' => MedioPago::query()
                ->where('activo', true)
                ->orderBy('orden')
                ->get()
                ->map(fn (MedioPago $m) => [
                    'id' => $m->id,
                    'codigo' => $m->codigo_dian,
                    'nombre' => $m->nombre,
                ]),
            'iva' => VentaService::IVA,
            'siguiente' => $configuracion->prefijo.$configuracion->siguiente_numero,
            'caja' => $caja?->id,
            'rutas' => [
                'registrar' => route('ventas.store'),
                'ventas' => route('ventas.index'),
                'caja' => route('caja.index'),
            ],
        ];

        return view('pos.index', [
            'datos' => $datos,
            'caja' => $caja,
            'faltaNit' => blank($configuracion->nit_emisor),
        ]);
    }
}
