@extends('layouts.app')

@section('titulo', 'Facturas de proveedores')

@use('App\Services\ApiDianService')
@use('Carbon\CarbonInterface')

@php
  $estadoConsulta = $resultado['estado'] ?? null;
@endphp

@section('contenido')
  <main class="flex-1 overflow-y-auto scroll-thin p-6">
    <div class="mb-4">
      <h1 class="text-2xl font-extrabold">Facturas de proveedores</h1>
      <p class="text-sm text-gray-500">Inicio · Facturas de proveedores</p>
    </div>

    @if ($faltaEnlace)
      <div class="mb-4 bg-amber-50 text-amber-800 rounded-lg p-3 text-sm">Falta el enlace de la DIAN. Péguelo en <a href="{{ route('configuracion.edit') }}" class="text-brand font-semibold">Configuración</a>: es el enlace con token que la DIAN envía al correo de la empresa.</div>
    @endif
    @if (! $consultasConfiguradas)
      <div class="mb-4 bg-amber-50 text-amber-800 rounded-lg p-3 text-sm">Falta configurar APIDIAN_URL y APIDIAN_API_KEY en el .env del servidor.</div>
    @endif
    @if ($errors->any())
      <div class="mb-4 rounded-lg bg-red-50 text-red-700 p-3 text-sm">
        @foreach ($errors->all() as $error)
          <p>{{ $error }}</p>
        @endforeach
      </div>
    @endif

    <div class="bg-white rounded-2xl border border-gray-200">
      <form method="POST" action="{{ route('facturas-proveedores.consultar') }}" class="flex flex-wrap items-center gap-3 p-4 border-b border-gray-100 text-sm">
        @csrf
        <label for="fecha_desde" class="text-xs font-semibold text-gray-500">Desde</label>
        <input id="fecha_desde" type="date" name="fecha_desde" value="{{ old('fecha_desde', $desde->format('Y-m-d')) }}" max="{{ now()->format('Y-m-d') }}" required class="px-3 py-2 rounded-lg border border-gray-200 text-sm">
        <label for="fecha_hasta" class="text-xs font-semibold text-gray-500">Hasta</label>
        <input id="fecha_hasta" type="date" name="fecha_hasta" value="{{ old('fecha_hasta', $hasta->format('Y-m-d')) }}" max="{{ now()->format('Y-m-d') }}" required class="px-3 py-2 rounded-lg border border-gray-200 text-sm">
        <button type="submit" data-enviando="Consultando…" class="px-4 py-2 rounded-lg bg-brand text-white text-sm font-semibold hover:bg-brand-dark disabled:opacity-40">Consultar en la DIAN</button>
      </form>

      @if ($estadoConsulta === ApiDianService::CONSULTA_EN_CURSO)
        <div class="p-4">
          <div class="bg-amber-50 text-amber-800 rounded-lg p-3 text-sm">
            <p class="font-semibold">Consultando en la DIAN…</p>
            <p>La consulta del {{ $desde->format('d/m/Y') }} al {{ $hasta->format('d/m/Y') }} sigue en curso y puede tardar varios minutos. Esta página se actualiza sola cada 10 segundos (última revisión {{ now()->format('H:i:s') }}).</p>
          </div>
        </div>
      @elseif ($estadoConsulta === ApiDianService::CONSULTA_ERROR)
        <div class="p-4">
          <div class="rounded-lg bg-red-50 text-red-700 p-3 text-sm break-words">{{ $resultado['mensaje'] }}</div>
        </div>
      @elseif ($estadoConsulta === ApiDianService::CONSULTA_TERMINADA)
        <div class="overflow-x-auto">
          <table class="w-full text-sm">
            <thead>
              <tr class="text-left text-xs uppercase tracking-wide text-gray-400 border-b border-gray-100">
                <th class="px-4 py-3 font-semibold">Proveedor</th>
                <th class="px-4 py-3 font-semibold">Número</th>
                <th class="px-4 py-3 font-semibold">Fecha</th>
                <th class="px-4 py-3 font-semibold">CUFE</th>
                <th class="px-4 py-3 font-semibold text-right">Total</th>
              </tr>
            </thead>
            <tbody>
              @forelse ($resultado['facturas'] as $factura)
                <tr class="border-b border-gray-100 last:border-0 hover:bg-gray-50">
                  <td class="px-4 py-3">
                    <p class="font-semibold">{{ $factura['proveedor'] ?? '—' }}</p>
                    <p class="text-gray-500">{{ $factura['nit'] ? 'NIT '.$factura['nit'] : '' }}</p>
                  </td>
                  <td class="px-4 py-3 whitespace-nowrap">
                    <p>{{ $factura['numero'] ?? '—' }}</p>
                    @if ($factura['tipo'])
                      <p class="text-xs text-gray-500">{{ $factura['tipo'] }}{{ $factura['suma'] ? '' : ' · no suma al total' }}</p>
                    @endif
                  </td>
                  <td class="px-4 py-3 whitespace-nowrap text-gray-600">{{ $factura['fecha'] instanceof CarbonInterface ? $factura['fecha']->format('d/m/Y') : ($factura['fecha'] ?? '—') }}</td>
                  <td class="px-4 py-3 text-gray-600"><code class="break-all text-xs">{{ $factura['cufe'] ?? '—' }}</code></td>
                  <td class="px-4 py-3 text-right font-semibold whitespace-nowrap">
                    @if ($factura['total'] !== null)
                      @pesos($factura['total'])
                    @else
                      —
                    @endif
                  </td>
                </tr>
              @empty
                <tr>
                  <td colspan="5" class="px-4 py-10 text-center text-gray-400">
                    <div class="text-4xl mb-2">🧾</div>
                    La DIAN no tiene facturas recibidas en ese rango.
                  </td>
                </tr>
              @endforelse
            </tbody>
          </table>
        </div>
        <div class="p-4 border-t border-gray-100 space-y-2 text-sm sm:w-80 sm:ml-auto">
          <div class="flex justify-between"><span class="text-gray-500">Documentos</span><span>{{ count($resultado['facturas']) }}</span></div>
          <div class="flex justify-between text-lg font-extrabold pt-2 border-t border-gray-100"><span>Total del rango</span><span>@pesos($resultado['total'])</span></div>
        </div>
      @else
        <div class="px-4 py-10 text-center text-gray-400 text-sm">
          <div class="text-4xl mb-2">🧾</div>
          Elija el rango de fechas y presione Consultar en la DIAN.
        </div>
      @endif

      @if ($resultado && $resultado['respuesta'])
        <div class="p-4 border-t border-gray-100">
          <details class="bg-gray-50 rounded-lg p-3 text-xs"><summary class="font-semibold cursor-pointer">Respuesta del API</summary><pre class="mt-2 whitespace-pre-wrap break-all">{{ json_encode($resultado['respuesta'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre></details>
        </div>
      @endif
    </div>
  </main>
@endsection

@if ($estadoConsulta === ApiDianService::CONSULTA_EN_CURSO)
  @push('scripts')
    <script>setTimeout(() => location.reload(), 10000);</script>
  @endpush
@endif
