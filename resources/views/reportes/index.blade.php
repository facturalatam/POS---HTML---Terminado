@extends('layouts.app')

@section('titulo', 'Reportes')

@section('contenido')
  @php
    $rango = ['desde' => $desde->format('Y-m-d'), 'hasta' => $hasta->format('Y-m-d')];
    $exportar = 'px-4 py-2 rounded-lg border border-gray-200 bg-white text-sm font-semibold text-gray-600 hover:bg-gray-50';
  @endphp
  <main class="flex-1 overflow-y-auto scroll-thin p-6">
    <div class="mb-4">
      <h1 class="text-2xl font-extrabold">Reportes de ventas</h1>
      <p class="text-sm text-gray-500">Inicio · Reportes</p>
    </div>

    @if ($errors->any())
      <div class="mb-4 rounded-lg bg-red-50 text-red-700 p-3 text-sm">
        @foreach ($errors->all() as $error)
          <p>{{ $error }}</p>
        @endforeach
      </div>
    @endif

    <div class="space-y-6">
      <form method="GET" action="{{ route('reportes.index') }}" class="bg-white rounded-2xl border border-gray-200 flex flex-wrap items-center gap-3 p-4 text-sm">
        <label for="desde" class="text-xs font-semibold text-gray-500">Desde</label>
        <input id="desde" name="desde" type="date" value="{{ $rango['desde'] }}" required class="px-3 py-2 rounded-lg border border-gray-200 text-sm">
        <label for="hasta" class="text-xs font-semibold text-gray-500">Hasta</label>
        <input id="hasta" name="hasta" type="date" value="{{ $rango['hasta'] }}" required class="px-3 py-2 rounded-lg border border-gray-200 text-sm">
        <button type="submit" class="px-4 py-2 rounded-lg border border-gray-200 font-semibold text-gray-600 hover:bg-gray-50">Filtrar</button>
        @if ($filtrado)
          <a href="{{ route('reportes.index') }}" class="text-brand font-semibold">Quitar filtro</a>
        @endif
      </form>

      <!-- ---------- Por día ---------- -->
      <section class="bg-white rounded-2xl border border-gray-200">
        <div class="p-4 border-b border-gray-100 flex flex-wrap items-center justify-between gap-3">
          <h2 class="font-bold text-lg">Ventas por día</h2>
          @if ($porDia['filas']->isNotEmpty())
            <a href="{{ route('reportes.csv', ['reporte' => 'dia'] + $rango) }}" class="{{ $exportar }}">Exportar Excel</a>
          @endif
        </div>
        <div class="overflow-x-auto">
          <table class="w-full text-sm">
            <thead>
              <tr class="text-left text-xs uppercase tracking-wide text-gray-400 border-b border-gray-100">
                <th class="px-4 py-3 font-semibold">Fecha</th>
                <th class="px-4 py-3 font-semibold text-right whitespace-nowrap">Ventas</th>
                <th class="px-4 py-3 font-semibold text-right whitespace-nowrap">Subtotal</th>
                <th class="px-4 py-3 font-semibold text-right whitespace-nowrap">IVA</th>
                <th class="px-4 py-3 font-semibold text-right whitespace-nowrap">Total</th>
              </tr>
            </thead>
            <tbody>
              @forelse ($porDia['filas'] as $fila)
                <tr class="border-b border-gray-100 last:border-0 hover:bg-gray-50">
                  <td class="px-4 py-3 whitespace-nowrap">{{ $fila->dia->format('d/m/Y') }}</td>
                  <td class="px-4 py-3 text-right whitespace-nowrap text-gray-600">{{ $fila->ventas }}</td>
                  <td class="px-4 py-3 text-right whitespace-nowrap">@pesos($fila->subtotal)</td>
                  <td class="px-4 py-3 text-right whitespace-nowrap">@pesos($fila->iva)</td>
                  <td class="px-4 py-3 text-right font-semibold whitespace-nowrap">@pesos($fila->total)</td>
                </tr>
              @empty
                <tr>
                  <td colspan="5" class="px-4 py-10 text-center text-gray-400">
                    <div class="text-4xl mb-2">📊</div>
                    No hay ventas en ese rango de fechas.
                  </td>
                </tr>
              @endforelse
            </tbody>
            @if ($porDia['filas']->isNotEmpty())
              <tfoot>
                <tr class="border-t border-gray-200 font-extrabold">
                  <td class="px-4 py-3">Total</td>
                  <td class="px-4 py-3 text-right whitespace-nowrap">{{ $porDia['totales']['ventas'] }}</td>
                  <td class="px-4 py-3 text-right whitespace-nowrap">@pesos($porDia['totales']['subtotal'])</td>
                  <td class="px-4 py-3 text-right whitespace-nowrap">@pesos($porDia['totales']['iva'])</td>
                  <td class="px-4 py-3 text-right whitespace-nowrap">@pesos($porDia['totales']['total'])</td>
                </tr>
              </tfoot>
            @endif
          </table>
        </div>
      </section>

      <!-- ---------- Por producto ---------- -->
      <section class="bg-white rounded-2xl border border-gray-200">
        <div class="p-4 border-b border-gray-100 flex flex-wrap items-center justify-between gap-3">
          <h2 class="font-bold text-lg">Ventas por producto</h2>
          @if ($porProducto['filas']->isNotEmpty())
            <a href="{{ route('reportes.csv', ['reporte' => 'producto'] + $rango) }}" class="{{ $exportar }}">Exportar Excel</a>
          @endif
        </div>
        <div class="overflow-x-auto">
          <table class="w-full text-sm">
            <thead>
              <tr class="text-left text-xs uppercase tracking-wide text-gray-400 border-b border-gray-100">
                <th class="px-4 py-3 font-semibold">Código</th>
                <th class="px-4 py-3 font-semibold">Producto</th>
                <th class="px-4 py-3 font-semibold text-right whitespace-nowrap">Cant.</th>
                <th class="px-4 py-3 font-semibold text-right whitespace-nowrap">Subtotal</th>
                <th class="px-4 py-3 font-semibold text-right whitespace-nowrap">IVA</th>
                <th class="px-4 py-3 font-semibold text-right whitespace-nowrap">Total</th>
              </tr>
            </thead>
            <tbody>
              @forelse ($porProducto['filas'] as $fila)
                <tr class="border-b border-gray-100 last:border-0 hover:bg-gray-50">
                  <td class="px-4 py-3 text-gray-500 whitespace-nowrap">{{ $fila->codigo }}</td>
                  <td class="px-4 py-3 font-semibold">{{ $fila->descripcion }}</td>
                  <td class="px-4 py-3 text-right whitespace-nowrap">{{ $fila->cantidad }}</td>
                  <td class="px-4 py-3 text-right whitespace-nowrap">@pesos($fila->subtotal)</td>
                  <td class="px-4 py-3 text-right whitespace-nowrap">@pesos($fila->iva)</td>
                  <td class="px-4 py-3 text-right font-semibold whitespace-nowrap">@pesos($fila->total)</td>
                </tr>
              @empty
                <tr>
                  <td colspan="6" class="px-4 py-10 text-center text-gray-400">
                    <div class="text-4xl mb-2">📊</div>
                    No hay ventas en ese rango de fechas.
                  </td>
                </tr>
              @endforelse
            </tbody>
            @if ($porProducto['filas']->isNotEmpty())
              <tfoot>
                <tr class="border-t border-gray-200 font-extrabold">
                  <td class="px-4 py-3" colspan="2">Total</td>
                  <td class="px-4 py-3 text-right whitespace-nowrap">{{ $porProducto['totales']['cantidad'] }}</td>
                  <td class="px-4 py-3 text-right whitespace-nowrap">@pesos($porProducto['totales']['subtotal'])</td>
                  <td class="px-4 py-3 text-right whitespace-nowrap">@pesos($porProducto['totales']['iva'])</td>
                  <td class="px-4 py-3 text-right whitespace-nowrap">@pesos($porProducto['totales']['total'])</td>
                </tr>
              </tfoot>
            @endif
          </table>
        </div>
      </section>

      <!-- ---------- Por medio de pago ---------- -->
      <section class="bg-white rounded-2xl border border-gray-200">
        <div class="p-4 border-b border-gray-100 flex flex-wrap items-center justify-between gap-3">
          <h2 class="font-bold text-lg">Ventas por medio de pago</h2>
          @if ($porMedioPago['filas']->isNotEmpty())
            <a href="{{ route('reportes.csv', ['reporte' => 'medio-pago'] + $rango) }}" class="{{ $exportar }}">Exportar Excel</a>
          @endif
        </div>
        <div class="overflow-x-auto">
          <table class="w-full text-sm">
            <thead>
              <tr class="text-left text-xs uppercase tracking-wide text-gray-400 border-b border-gray-100">
                <th class="px-4 py-3 font-semibold">Medio de pago</th>
                <th class="px-4 py-3 font-semibold text-right whitespace-nowrap">Ventas</th>
                <th class="px-4 py-3 font-semibold text-right whitespace-nowrap">Subtotal</th>
                <th class="px-4 py-3 font-semibold text-right whitespace-nowrap">IVA</th>
                <th class="px-4 py-3 font-semibold text-right whitespace-nowrap">Total</th>
              </tr>
            </thead>
            <tbody>
              @forelse ($porMedioPago['filas'] as $fila)
                <tr class="border-b border-gray-100 last:border-0 hover:bg-gray-50">
                  <td class="px-4 py-3 font-semibold">{{ $fila->medio_pago }}</td>
                  <td class="px-4 py-3 text-right whitespace-nowrap text-gray-600">{{ $fila->ventas }}</td>
                  <td class="px-4 py-3 text-right whitespace-nowrap">@pesos($fila->subtotal)</td>
                  <td class="px-4 py-3 text-right whitespace-nowrap">@pesos($fila->iva)</td>
                  <td class="px-4 py-3 text-right font-semibold whitespace-nowrap">@pesos($fila->total)</td>
                </tr>
              @empty
                <tr>
                  <td colspan="5" class="px-4 py-10 text-center text-gray-400">
                    <div class="text-4xl mb-2">📊</div>
                    No hay ventas en ese rango de fechas.
                  </td>
                </tr>
              @endforelse
            </tbody>
            @if ($porMedioPago['filas']->isNotEmpty())
              <tfoot>
                <tr class="border-t border-gray-200 font-extrabold">
                  <td class="px-4 py-3">Total</td>
                  <td class="px-4 py-3 text-right whitespace-nowrap">{{ $porMedioPago['totales']['ventas'] }}</td>
                  <td class="px-4 py-3 text-right whitespace-nowrap">@pesos($porMedioPago['totales']['subtotal'])</td>
                  <td class="px-4 py-3 text-right whitespace-nowrap">@pesos($porMedioPago['totales']['iva'])</td>
                  <td class="px-4 py-3 text-right whitespace-nowrap">@pesos($porMedioPago['totales']['total'])</td>
                </tr>
              </tfoot>
            @endif
          </table>
        </div>
      </section>
    </div>
  </main>
@endsection
