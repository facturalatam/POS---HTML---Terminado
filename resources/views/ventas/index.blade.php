@extends('layouts.app')

@section('titulo', 'Ventas')

@section('contenido')
  <main class="flex-1 overflow-y-auto scroll-thin p-6">
    <div class="flex flex-wrap items-center justify-between gap-4 mb-4">
      <div>
        <h1 class="text-2xl font-extrabold">Ventas</h1>
        <p class="text-sm text-gray-500">Inicio · Ventas</p>
      </div>
      <a href="{{ route('pos') }}" class="px-4 py-2 rounded-lg bg-brand text-white text-sm font-semibold hover:bg-brand-dark">+ Nueva venta</a>
    </div>

    <div class="bg-white rounded-2xl border border-gray-200">
      <form method="GET" action="{{ route('ventas.index') }}" class="flex flex-wrap items-center gap-3 p-4 border-b border-gray-100 text-sm">
        <label for="estado" class="text-xs font-semibold text-gray-500">Estado</label>
        <select id="estado" name="estado" class="px-3 py-2 rounded-lg border border-gray-200 text-sm">
          <option value="">Todos</option>
          @foreach ($estados as $valor => $texto)
            <option value="{{ $valor }}" @selected($estado === $valor)>{{ $texto }}</option>
          @endforeach
        </select>
        <button type="submit" class="px-4 py-2 rounded-lg border border-gray-200 font-semibold text-gray-600 hover:bg-gray-50">Filtrar</button>
        @if ($estado)
          <a href="{{ route('ventas.index') }}" class="text-brand font-semibold">Quitar filtro</a>
        @endif
      </form>

      <div class="overflow-x-auto">
        <table class="w-full text-sm">
          <thead>
            <tr class="text-left text-xs uppercase tracking-wide text-gray-400 border-b border-gray-100">
              <th class="px-4 py-3 font-semibold">Número</th>
              <th class="px-4 py-3 font-semibold">Fecha</th>
              <th class="px-4 py-3 font-semibold">Cliente</th>
              <th class="px-4 py-3 font-semibold">Cajero</th>
              <th class="px-4 py-3 font-semibold">Medio de pago</th>
              <th class="px-4 py-3 font-semibold text-right">Total</th>
              <th class="px-4 py-3 font-semibold">Estado</th>
              <th class="px-4 py-3"></th>
            </tr>
          </thead>
          <tbody>
            @forelse ($ventas as $venta)
              <tr class="border-b border-gray-100 last:border-0 hover:bg-gray-50">
                <td class="px-4 py-3 font-semibold whitespace-nowrap">
                  <a href="{{ route('ventas.show', $venta) }}" class="text-brand">{{ $venta->numero_completo }}</a>
                </td>
                <td class="px-4 py-3 whitespace-nowrap text-gray-600">{{ $venta->fecha->format('d/m/Y H:i') }}</td>
                <td class="px-4 py-3">{{ $venta->cliente->nombre }}</td>
                <td class="px-4 py-3 text-gray-600">{{ $venta->cajero->nombre }}</td>
                <td class="px-4 py-3 text-gray-600">{{ $venta->medioPago->nombre }}</td>
                <td class="px-4 py-3 text-right font-semibold whitespace-nowrap">@pesos($venta->total)</td>
                <td class="px-4 py-3">@include('ventas._estado', ['venta' => $venta])</td>
                <td class="px-4 py-3 text-right">
                  <a href="{{ route('ventas.show', $venta) }}" class="text-brand font-semibold">Ver</a>
                </td>
              </tr>
            @empty
              <tr>
                <td colspan="8" class="px-4 py-10 text-center text-gray-400">
                  <div class="text-4xl mb-2">🧾</div>
                  {{ $estado ? 'No hay ventas con ese estado.' : 'Todavía no hay ventas.' }}
                </td>
              </tr>
            @endforelse
          </tbody>
        </table>
      </div>

      @if ($ventas->hasPages())
        <div class="flex flex-wrap items-center justify-between gap-3 p-4 border-t border-gray-100 text-sm">
          <span class="text-gray-500">Página {{ $ventas->currentPage() }} de {{ $ventas->lastPage() }} · {{ $ventas->total() }} ventas</span>
          <div class="flex gap-2">
            @if ($ventas->onFirstPage())
              <span class="px-4 py-2 rounded-lg border border-gray-200 font-semibold text-gray-300">Anterior</span>
            @else
              <a href="{{ $ventas->previousPageUrl() }}" class="px-4 py-2 rounded-lg border border-gray-200 font-semibold text-gray-600 hover:bg-gray-50">Anterior</a>
            @endif
            @if ($ventas->hasMorePages())
              <a href="{{ $ventas->nextPageUrl() }}" class="px-4 py-2 rounded-lg border border-gray-200 font-semibold text-gray-600 hover:bg-gray-50">Siguiente</a>
            @else
              <span class="px-4 py-2 rounded-lg border border-gray-200 font-semibold text-gray-300">Siguiente</span>
            @endif
          </div>
        </div>
      @endif
    </div>
  </main>
@endsection
