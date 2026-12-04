@extends('layouts.app')

@section('titulo', 'Caja')

@section('contenido')
  <main class="flex-1 overflow-y-auto scroll-thin p-6">
    <div class="flex flex-wrap items-center justify-between gap-4 mb-4">
      <div>
        <h1 class="text-2xl font-extrabold">Caja</h1>
        <p class="text-sm text-gray-500">Inicio · Caja</p>
      </div>
      @if ($abierta)
        <div class="flex flex-wrap gap-2">
          <a href="{{ route('caja.arqueos', $abierta) }}" class="px-4 py-2 rounded-lg border border-gray-200 bg-white text-sm font-semibold text-gray-600 hover:bg-gray-50">Arqueo de caja</a>
          <a href="{{ route('pos') }}" class="px-4 py-2 rounded-lg bg-brand text-white text-sm font-semibold hover:bg-brand-dark">Ir al punto de venta</a>
        </div>
      @endif
    </div>

    @if (session('estado'))
      <div class="mb-4 rounded-lg bg-brand-soft text-brand p-3 text-sm font-semibold">{{ session('estado') }}</div>
    @endif
    @if ($errors->any())
      <div class="mb-4 rounded-lg bg-red-50 text-red-700 p-3 text-sm">
        @foreach ($errors->all() as $error)
          <p>{{ $error }}</p>
        @endforeach
      </div>
    @endif

    @if ($abierta)
      <!-- ---------- Caja abierta ---------- -->
      <section class="bg-white rounded-2xl border border-gray-200 w-full max-w-lg mb-6">
        <div class="flex items-center justify-between gap-2 p-4 border-b border-gray-100">
          <h2 class="font-bold text-lg">Caja abierta #{{ $abierta->id }}</h2>
          <span class="inline-block text-xs font-semibold px-3 py-1 rounded-full whitespace-nowrap bg-green-100 text-green-700">Abierta</span>
        </div>
        <div class="p-4 grid grid-cols-2 gap-3 text-sm">
          <div><p class="text-xs text-gray-500">Cajero responsable</p><p class="font-semibold">{{ auth()->user()->nombre }}</p></div>
          <div><p class="text-xs text-gray-500">Apertura</p><p class="font-semibold">{{ $abierta->abierta_en->format('d/m/Y H:i') }}</p></div>
          <div><p class="text-xs text-gray-500">Base inicial</p><p class="font-semibold">@pesos($abierta->base_inicial)</p></div>
          <div><p class="text-xs text-gray-500">Ventas</p><p class="font-semibold">{{ $abierta->ventas_count }}</p></div>
        </div>
        <div class="p-4 border-t border-gray-100 text-sm">
          <div class="flex justify-between text-lg font-extrabold"><span>Total vendido</span><span>@pesos($abierta->ventas_sum_total ?? 0)</span></div>
        </div>
        <div class="flex justify-end p-4 border-t border-gray-100">
          <a href="{{ route('caja.show', $abierta) }}" class="px-4 py-2 rounded-lg bg-brand text-white text-sm font-semibold hover:bg-brand-dark">Ver resumen y cerrar</a>
        </div>
      </section>
    @else
      <!-- ---------- Abrir caja ---------- -->
      <form method="POST" action="{{ route('caja.abrir') }}" class="bg-white rounded-2xl border border-gray-200 w-full max-w-lg p-6 space-y-3 text-sm mb-6">
        @csrf
        <h2 class="text-lg font-bold">Abrir caja</h2>

        <div class="text-xs bg-amber-50 text-amber-800 rounded-lg p-3">No tiene una caja abierta. Abra la caja con el efectivo con el que empieza el turno para poder vender.</div>

        <div class="grid grid-cols-2 gap-3">
          <label class="block">Cajero responsable <input value="{{ auth()->user()->nombre }}" readonly class="mt-1 w-full px-3 py-2 rounded-lg border border-gray-200 bg-gray-50 text-gray-600"></label>
          <label class="block">Base inicial <input name="base_inicial" type="number" min="0" step="0.01" value="{{ old('base_inicial') }}" required autofocus class="mt-1 w-full px-3 py-2 rounded-lg border border-gray-200 focus:outline-none focus:ring-2 focus:ring-brand/30" placeholder="efectivo al abrir"></label>
        </div>

        <p class="text-xs text-gray-500">La fecha y hora de apertura se toman al guardar.</p>

        <div class="flex justify-end gap-2 pt-2">
          <a href="{{ route('pos') }}" class="px-4 py-2 rounded-lg border border-gray-200 font-semibold">Cancelar</a>
          <button type="submit" data-enviando="Abriendo…" class="px-4 py-2 rounded-lg bg-brand text-white font-semibold hover:bg-brand-dark disabled:opacity-40">Abrir caja</button>
        </div>
      </form>
    @endif

    <!-- ---------- Cajas ---------- -->
    <div class="bg-white rounded-2xl border border-gray-200">
      <div class="p-4 border-b border-gray-100">
        <h2 class="font-bold text-lg">{{ auth()->user()->esAdmin() ? 'Cajas' : 'Mis cajas' }}</h2>
      </div>

      <div class="overflow-x-auto">
        <table class="w-full text-sm">
          <thead>
            <tr class="text-left text-xs uppercase tracking-wide text-gray-400 border-b border-gray-100">
              <th class="px-4 py-3 font-semibold">Caja</th>
              <th class="px-4 py-3 font-semibold">Cajero</th>
              <th class="px-4 py-3 font-semibold">Apertura</th>
              <th class="px-4 py-3 font-semibold text-right">Base inicial</th>
              <th class="px-4 py-3 font-semibold text-right">Ventas</th>
              <th class="px-4 py-3 font-semibold text-right">Total vendido</th>
              <th class="px-4 py-3 font-semibold">Estado</th>
              <th class="px-4 py-3 font-semibold">Cierre</th>
              <th class="px-4 py-3"></th>
            </tr>
          </thead>
          <tbody>
            @forelse ($cajas as $caja)
              <tr class="border-b border-gray-100 last:border-0 hover:bg-gray-50">
                <td class="px-4 py-3 whitespace-nowrap"><a href="{{ route('caja.show', $caja) }}" class="text-brand font-semibold">Caja #{{ $caja->id }}</a></td>
                <td class="px-4 py-3 text-gray-600">{{ $caja->cajero->nombre }}</td>
                <td class="px-4 py-3 whitespace-nowrap text-gray-600">{{ $caja->abierta_en->format('d/m/Y H:i') }}</td>
                <td class="px-4 py-3 text-right whitespace-nowrap">@pesos($caja->base_inicial)</td>
                <td class="px-4 py-3 text-right">{{ $caja->ventas_count }}</td>
                <td class="px-4 py-3 text-right font-semibold whitespace-nowrap">@pesos($caja->ventas_sum_total ?? 0)</td>
                <td class="px-4 py-3">
                  @if ($caja->estaAbierta())
                    <span class="inline-block text-xs font-semibold px-3 py-1 rounded-full whitespace-nowrap bg-green-100 text-green-700">Abierta</span>
                  @else
                    <span class="inline-block text-xs font-semibold px-3 py-1 rounded-full whitespace-nowrap bg-gray-100 text-gray-600">Cerrada</span>
                  @endif
                </td>
                <td class="px-4 py-3 whitespace-nowrap text-gray-600">{{ $caja->cerrada_en?->format('d/m/Y H:i') ?? '—' }}</td>
                <td class="px-4 py-3 text-right"><a href="{{ route('caja.show', $caja) }}" class="text-brand font-semibold">Ver</a></td>
              </tr>
            @empty
              <tr>
                <td colspan="9" class="px-4 py-10 text-center text-gray-400">
                  <div class="text-4xl mb-2">💵</div>
                  Todavía no hay cajas.
                </td>
              </tr>
            @endforelse
          </tbody>
        </table>
      </div>

      @if ($cajas->hasPages())
        <div class="flex flex-wrap items-center justify-between gap-3 p-4 border-t border-gray-100 text-sm">
          <span class="text-gray-500">Página {{ $cajas->currentPage() }} de {{ $cajas->lastPage() }} · {{ $cajas->total() }} cajas</span>
          <div class="flex gap-2">
            @if ($cajas->onFirstPage())
              <span class="px-4 py-2 rounded-lg border border-gray-200 font-semibold text-gray-300">Anterior</span>
            @else
              <a href="{{ $cajas->previousPageUrl() }}" class="px-4 py-2 rounded-lg border border-gray-200 font-semibold text-gray-600 hover:bg-gray-50">Anterior</a>
            @endif
            @if ($cajas->hasMorePages())
              <a href="{{ $cajas->nextPageUrl() }}" class="px-4 py-2 rounded-lg border border-gray-200 font-semibold text-gray-600 hover:bg-gray-50">Siguiente</a>
            @else
              <span class="px-4 py-2 rounded-lg border border-gray-200 font-semibold text-gray-300">Siguiente</span>
            @endif
          </div>
        </div>
      @endif
    </div>
  </main>
@endsection
