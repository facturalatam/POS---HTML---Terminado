@extends('layouts.app')

@section('titulo', 'Caja #'.$caja->id)

@section('contenido')
  @php
    $sinAceptar = $resumen['sin_aceptar'];
    $confirmar = "¿Cerrar la caja #{$caja->id}? Después de cerrarla no podrá vender con ella.";
    if ($sinAceptar > 0) {
      $confirmar .= $sinAceptar === 1
        ? ' Hay 1 documento sin aceptar en la DIAN.'
        : " Hay {$sinAceptar} documentos sin aceptar en la DIAN.";
    }
  @endphp
  <main class="flex-1 overflow-y-auto scroll-thin p-6 print:p-0 print:overflow-visible">
    <div class="hidden print:block mb-4 text-sm">
      <p class="text-lg font-extrabold">Facturalatam POS</p>
      @if ($nit)
        <p>NIT {{ $nit }}</p>
      @endif
      <p class="font-bold">Cierre de caja #{{ $caja->id }}</p>
      <p class="text-gray-500">Generado el {{ now()->format('d/m/Y H:i') }}</p>
    </div>

    <div class="flex flex-wrap items-center justify-between gap-4 mb-4 print:hidden">
      <div>
        <h1 class="text-2xl font-extrabold">Caja #{{ $caja->id }}</h1>
        <p class="text-sm text-gray-500"><a href="{{ route('caja.index') }}" class="hover:text-brand">Caja</a> · Caja #{{ $caja->id }}</p>
      </div>
      <div class="flex flex-wrap gap-2">
        <button type="button" data-imprimir class="px-4 py-2 rounded-lg border border-gray-200 bg-white text-sm font-semibold text-gray-600 hover:bg-gray-50">Imprimir</button>
        <a href="{{ route('caja.arqueos', $caja) }}" class="px-4 py-2 rounded-lg border border-gray-200 bg-white text-sm font-semibold text-gray-600 hover:bg-gray-50">{{ $caja->estaAbierta() ? 'Arqueo de caja' : 'Ver arqueos' }}</a>
        @if ($caja->estaAbierta())
          <form method="POST" action="{{ route('caja.cerrar', $caja) }}" data-confirmar="{{ $confirmar }}">
            @csrf
            <button type="submit" data-enviando="Cerrando…" class="px-4 py-2 rounded-lg bg-brand text-white text-sm font-semibold hover:bg-brand-dark disabled:opacity-40">Cerrar caja</button>
          </form>
        @endif
      </div>
    </div>

    <div class="print:hidden">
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
      @if ($sinAceptar > 0)
        <div class="mb-4 rounded-lg bg-amber-50 text-amber-800 p-3 text-sm">
          {{ $sinAceptar === 1 ? 'Hay 1 documento sin aceptar en la DIAN.' : "Hay {$sinAceptar} documentos sin aceptar en la DIAN." }}
          Consulte su estado o reenvíelos desde su detalle en Ventas; el cierre no los anula.
        </div>
      @endif
    </div>

    <div class="grid lg:grid-cols-3 gap-6">
      <div class="lg:col-span-2 space-y-6">
        <!-- ---------- Totales por medio de pago ---------- -->
        <section class="bg-white rounded-2xl border border-gray-200 print:break-inside-avoid">
          <div class="p-4 border-b border-gray-100">
            <h2 class="font-bold text-lg">Totales por medio de pago</h2>
          </div>
          <div class="overflow-x-auto">
            <table class="w-full text-sm">
              <thead>
                <tr class="text-left text-xs uppercase tracking-wide text-gray-400 border-b border-gray-100">
                  <th class="px-4 py-3 font-semibold">Medio de pago</th>
                  <th class="px-4 py-3 font-semibold text-right whitespace-nowrap">Documentos</th>
                  <th class="px-4 py-3 font-semibold text-right whitespace-nowrap">Total</th>
                </tr>
              </thead>
              <tbody>
                @foreach ($resumen['medios'] as $medio)
                  <tr class="border-b border-gray-100 last:border-0">
                    <td class="px-4 py-3 font-semibold">{{ $medio['nombre'] }}</td>
                    <td class="px-4 py-3 text-right">{{ $medio['cantidad'] }}</td>
                    <td class="px-4 py-3 text-right font-semibold whitespace-nowrap">@pesos($medio['total'])</td>
                  </tr>
                @endforeach
              </tbody>
            </table>
          </div>
          <div class="p-4 border-t border-gray-100 space-y-2 text-sm sm:w-80 sm:ml-auto">
            <div class="flex justify-between"><span class="text-gray-500">Base inicial</span><span>@pesos($caja->base_inicial)</span></div>
            <div class="flex justify-between"><span class="text-gray-500">Ventas en efectivo</span><span>@pesos($resumen['efectivo'])</span></div>
            <div class="flex justify-between font-semibold"><span class="text-gray-500">Efectivo esperado en caja</span><span>@pesos($resumen['efectivo_en_caja'])</span></div>
            <div class="flex justify-between text-lg font-extrabold pt-2 border-t border-gray-100"><span>Total del turno</span><span>@pesos($resumen['total'])</span></div>
          </div>
        </section>

        <!-- ---------- Documentos emitidos ---------- -->
        <section class="bg-white rounded-2xl border border-gray-200">
          <div class="p-4 border-b border-gray-100">
            <h2 class="font-bold text-lg">Documentos emitidos</h2>
          </div>
          <div class="overflow-x-auto print:overflow-visible">
            <table class="w-full text-sm">
              <thead>
                <tr class="text-left text-xs uppercase tracking-wide text-gray-400 border-b border-gray-100">
                  <th class="px-4 py-3 font-semibold">Número</th>
                  <th class="px-4 py-3 font-semibold whitespace-nowrap">Fecha y hora</th>
                  <th class="px-4 py-3 font-semibold">Cliente</th>
                  <th class="px-4 py-3 font-semibold">Medio de pago</th>
                  <th class="px-4 py-3 font-semibold text-right">Total</th>
                  <th class="px-4 py-3 font-semibold">Estado</th>
                  <th class="px-4 py-3 print:hidden"></th>
                </tr>
              </thead>
              <tbody>
                @forelse ($resumen['ventas'] as $venta)
                  @php
                    $fila = match ($venta->estado) {
                      'rechazada' => 'bg-red-50',
                      'error' => 'bg-orange-50',
                      default => 'hover:bg-gray-50',
                    };
                  @endphp
                  <tr class="border-b border-gray-100 last:border-0 break-inside-avoid {{ $fila }}">
                    <td class="px-4 py-3 whitespace-nowrap"><a href="{{ route('ventas.show', $venta) }}" class="text-brand font-semibold">{{ $venta->numero_completo }}</a></td>
                    <td class="px-4 py-3 whitespace-nowrap text-gray-600">{{ $venta->fecha->format('d/m/Y H:i') }}</td>
                    <td class="px-4 py-3 text-gray-600">{{ $venta->cliente->nombre }}</td>
                    <td class="px-4 py-3 text-gray-600">{{ $venta->medioPago->nombre }}</td>
                    <td class="px-4 py-3 text-right font-semibold whitespace-nowrap">@pesos($venta->total)</td>
                    <td class="px-4 py-3">@include('ventas._estado', ['venta' => $venta])</td>
                    <td class="px-4 py-3 text-right print:hidden"><a href="{{ route('ventas.show', $venta) }}" class="text-brand font-semibold">Ver</a></td>
                  </tr>
                @empty
                  <tr>
                    <td colspan="7" class="px-4 py-10 text-center text-gray-400">
                      <div class="text-4xl mb-2">🧾</div>
                      Todavía no hay documentos en esta caja.
                    </td>
                  </tr>
                @endforelse
              </tbody>
            </table>
          </div>
        </section>
      </div>

      <!-- ---------- Datos ---------- -->
      <aside class="bg-white rounded-2xl border border-gray-200 p-4 space-y-3 text-sm self-start print:order-first print:break-inside-avoid">
        <div class="flex items-center justify-between gap-2">
          <h2 class="font-bold text-lg">Datos de la caja</h2>
          @if ($caja->estaAbierta())
            <span class="inline-block text-xs font-semibold px-3 py-1 rounded-full whitespace-nowrap bg-green-100 text-green-700">Abierta</span>
          @else
            <span class="inline-block text-xs font-semibold px-3 py-1 rounded-full whitespace-nowrap bg-gray-100 text-gray-600">Cerrada</span>
          @endif
        </div>
        <div><p class="text-xs text-gray-500">Cajero</p><p class="font-semibold">{{ $caja->cajero->nombre }}</p></div>
        <div><p class="text-xs text-gray-500">Apertura</p><p class="font-semibold">{{ $caja->abierta_en->format('d/m/Y H:i:s') }}</p></div>
        <div><p class="text-xs text-gray-500">Cierre</p><p class="font-semibold">{{ $caja->cerrada_en?->format('d/m/Y H:i:s') ?? '—' }}</p></div>
        <div><p class="text-xs text-gray-500">Base inicial</p><p class="font-semibold">@pesos($caja->base_inicial)</p></div>
        <div><p class="text-xs text-gray-500">Documentos</p><p class="font-semibold">{{ $resumen['cantidad'] }}</p></div>
      </aside>
    </div>
  </main>
@endsection
