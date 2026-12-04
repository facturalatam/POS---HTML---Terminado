@extends('layouts.app')

@section('titulo', 'Venta '.$venta->numero_completo)

@section('contenido')
  <main class="flex-1 overflow-y-auto scroll-thin p-6">
    <div class="flex flex-wrap items-center justify-between gap-4 mb-4">
      <div>
        <h1 class="text-2xl font-extrabold">Venta {{ $venta->numero_completo }}</h1>
        <p class="text-sm text-gray-500"><a href="{{ route('ventas.index') }}" class="hover:text-brand">Ventas</a> · {{ $venta->numero_completo }}</p>
      </div>
      <div class="flex flex-wrap gap-2">
        @if ($venta->puedeConsultarEstado())
          <form method="POST" action="{{ route('ventas.estado', $venta) }}">
            @csrf
            <button type="submit" data-enviando="Consultando…" class="px-4 py-2 rounded-lg border border-gray-200 bg-white text-sm font-semibold text-gray-600 hover:bg-gray-50">Consultar estado en la DIAN</button>
          </form>
        @endif
        @if ($venta->puedeReenviarse())
          <form method="POST" action="{{ route('ventas.reenviar', $venta) }}" data-confirmar="¿Reenviar la factura {{ $venta->numero_completo }} a la DIAN con el mismo número?">
            @csrf
            <button type="submit" data-enviando="Reenviando…" class="px-4 py-2 rounded-lg bg-brand text-white text-sm font-semibold hover:bg-brand-dark disabled:opacity-40">Reenviar a la DIAN</button>
          </form>
        @endif
      </div>
    </div>

    @if ($venta->enEnvio())
      <div class="mb-4 rounded-lg bg-amber-50 text-amber-800 p-3 text-sm">La factura se está enviando a la DIAN. Recargue la página en un momento para ver el resultado.</div>
    @endif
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

    <div class="grid lg:grid-cols-3 gap-6">
      <div class="lg:col-span-2 space-y-6">
        <!-- ---------- Detalle ---------- -->
        <section class="bg-white rounded-2xl border border-gray-200">
          <div class="p-4 border-b border-gray-100">
            <h2 class="font-bold text-lg">Detalle</h2>
          </div>
          <div class="overflow-x-auto">
            <table class="w-full text-sm">
              <thead>
                <tr class="text-left text-xs uppercase tracking-wide text-gray-400 border-b border-gray-100">
                  <th class="px-4 py-3 font-semibold">Código</th>
                  <th class="px-4 py-3 font-semibold">Producto</th>
                  <th class="px-4 py-3 font-semibold text-right">Cant.</th>
                  <th class="px-4 py-3 font-semibold text-right">Precio</th>
                  <th class="px-4 py-3 font-semibold text-right">Base</th>
                  <th class="px-4 py-3 font-semibold text-right">IVA</th>
                  <th class="px-4 py-3 font-semibold text-right">Total</th>
                </tr>
              </thead>
              <tbody>
                @foreach ($venta->detalles as $detalle)
                  <tr class="border-b border-gray-100 last:border-0">
                    <td class="px-4 py-3 text-gray-500 whitespace-nowrap">{{ $detalle->codigo }}</td>
                    <td class="px-4 py-3 font-semibold">{{ $detalle->descripcion }}</td>
                    <td class="px-4 py-3 text-right">{{ $detalle->cantidad }}</td>
                    <td class="px-4 py-3 text-right whitespace-nowrap">@pesos($detalle->precio)</td>
                    <td class="px-4 py-3 text-right whitespace-nowrap">@pesos($detalle->base)</td>
                    <td class="px-4 py-3 text-right whitespace-nowrap">@pesos($detalle->iva)</td>
                    <td class="px-4 py-3 text-right font-semibold whitespace-nowrap">@pesos($detalle->total)</td>
                  </tr>
                @endforeach
              </tbody>
            </table>
          </div>
          <div class="p-4 border-t border-gray-100 space-y-2 text-sm sm:w-80 sm:ml-auto">
            <div class="flex justify-between"><span class="text-gray-500">Subtotal</span><span>@pesos($venta->subtotal)</span></div>
            <div class="flex justify-between"><span class="text-gray-500">IVA {{ (float) ($venta->detalles->first()?->porcentaje_iva ?? 19) }} %</span><span>@pesos($venta->iva)</span></div>
            <div class="flex justify-between text-lg font-extrabold pt-2 border-t border-gray-100"><span>Total</span><span>@pesos($venta->total)</span></div>
            <div class="flex justify-between pt-2"><span class="text-gray-500">Recibido</span><span>@pesos($venta->recibido)</span></div>
            <div class="flex justify-between font-semibold"><span class="text-gray-500">Cambio</span><span class="text-green-700">@pesos($venta->cambio)</span></div>
          </div>
        </section>

        <!-- ---------- Resultado del API ---------- -->
        <section class="bg-white rounded-2xl border border-gray-200 p-4 space-y-3 text-sm">
          <div class="flex items-center justify-between gap-2">
            <h2 class="font-bold text-lg">Factura electrónica</h2>
            @include('ventas._estado', ['venta' => $venta])
          </div>

          @if ($venta->mensaje)
            <div class="rounded-lg p-3 {{ in_array($venta->estado, ['aceptada', 'enviada'], true) ? 'bg-green-50 text-green-800' : 'bg-red-50 text-red-700' }}">
              <p class="font-semibold break-words">{{ $venta->mensaje }}</p>
            </div>
          @endif

          <div class="flex gap-4 items-start">
            @if ($venta->qr)
              <div id="qrVenta" class="shrink-0"></div>
            @endif
            <div class="space-y-2 min-w-0">
              @if ($venta->cufe)
                <p><span class="text-gray-500">CUFE</span><br><code class="break-all text-xs">{{ $venta->cufe }}</code></p>
              @endif
              @if ($venta->zip_key)
                <p><span class="text-gray-500">ZipKey (set de pruebas)</span><br><code class="break-all text-xs">{{ $venta->zip_key }}</code></p>
              @endif
              @php
                $enlacePdf = $venta->enlacePdf();
                $enlaceXml = $venta->enlaceXml();
              @endphp
              <div class="flex gap-2 flex-wrap">
                @if ($enlacePdf)
                  <a target="_blank" rel="noopener" href="{{ $enlacePdf }}" class="px-3 py-2 rounded-lg border border-gray-200 text-xs font-semibold">Ver PDF</a>
                @endif
                @if ($enlaceXml)
                  <a target="_blank" rel="noopener" href="{{ $enlaceXml }}" class="px-3 py-2 rounded-lg border border-gray-200 text-xs font-semibold">Ver XML</a>
                @endif
              </div>
              @if (($venta->url_pdf || $venta->url_xml) && ! $enlacePdf && ! $enlaceXml)
                <p class="text-xs text-amber-700">Para ver el PDF y el XML falta el NIT del emisor en Configuración.</p>
              @endif
              @if (! $venta->cufe && ! $venta->zip_key && ! $venta->mensaje)
                <p class="text-gray-500">Todavía no hay respuesta del API.</p>
              @endif
            </div>
          </div>

          <div class="grid md:grid-cols-2 gap-3">
            <details class="bg-gray-50 rounded-lg p-3 text-xs"><summary class="font-semibold cursor-pointer">JSON enviado</summary><pre class="mt-2 whitespace-pre-wrap break-all">{{ $venta->solicitud ? json_encode($venta->solicitud, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '' }}</pre></details>
            <details class="bg-gray-50 rounded-lg p-3 text-xs"><summary class="font-semibold cursor-pointer">Respuesta del API</summary><pre class="mt-2 whitespace-pre-wrap break-all">{{ $venta->respuesta ? json_encode($venta->respuesta, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '(sin respuesta del API)' }}</pre></details>
          </div>
        </section>
      </div>

      <!-- ---------- Datos ---------- -->
      <aside class="bg-white rounded-2xl border border-gray-200 p-4 space-y-3 text-sm self-start">
        <h2 class="font-bold text-lg">Datos de la venta</h2>
        <div><p class="text-xs text-gray-500">Fecha</p><p class="font-semibold">{{ $venta->fecha->format('d/m/Y H:i:s') }}</p></div>
        <div><p class="text-xs text-gray-500">Cliente</p><p class="font-semibold">{{ $venta->cliente->nombre }}</p><p class="text-gray-500">{{ $venta->cliente->numero_identificacion }}{{ $venta->cliente->dv !== null ? '-'.$venta->cliente->dv : '' }}</p></div>
        <div><p class="text-xs text-gray-500">Cajero</p><p class="font-semibold">{{ $venta->cajero->nombre }}</p></div>
        <div><p class="text-xs text-gray-500">Caja</p><p class="font-semibold">{{ $venta->caja ? 'Caja #'.$venta->caja->id.' · abierta '.$venta->caja->abierta_en->format('d/m/Y H:i') : 'Sin caja' }}</p></div>
        <div><p class="text-xs text-gray-500">Medio de pago</p><p class="font-semibold">{{ $venta->medioPago->nombre }} <span class="text-gray-400 font-normal">(código DIAN {{ $venta->medioPago->codigo_dian }})</span></p></div>
        <div><p class="text-xs text-gray-500">Resolución</p><p class="font-semibold">{{ $venta->resolucion }}</p></div>
        <div><p class="text-xs text-gray-500">Envíos al API</p><p class="font-semibold">{{ $venta->intentos }}{{ $venta->enviada_en ? ' · último '.$venta->enviada_en->format('d/m/Y H:i') : '' }}</p></div>
      </aside>
    </div>
  </main>
@endsection

@if ($venta->qr)
  @push('scripts')
    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
    <script>
      if (window.QRCode) new QRCode(document.getElementById('qrVenta'), { text: @json($venta->qr), width: 128, height: 128 });
    </script>
  @endpush
@endif
