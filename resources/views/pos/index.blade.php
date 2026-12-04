@extends('layouts.app')

@section('titulo', 'Punto de venta')

@section('cabecera')
  <div class="relative w-72 max-w-full">
    <input id="buscarGlobal" class="w-full pl-9 pr-3 py-2 rounded-lg border border-gray-200 text-sm focus:outline-none focus:ring-2 focus:ring-brand/30" placeholder="Buscar (Ctrl+K)">
    <span class="absolute left-3 top-2.5 text-gray-400 text-sm">⌕</span>
  </div>
@endsection

@section('contenido')
  <main class="flex-1 flex gap-6 p-6 overflow-hidden">
    <!-- ---------- Productos ---------- -->
    <section class="flex-1 flex flex-col min-w-0">
      <div class="flex items-center justify-between mb-4">
        <div>
          <h1 class="text-2xl font-extrabold">Punto de venta (POS)</h1>
          <p class="text-sm text-gray-500">Inicio · POS</p>
          @if ($caja)
            <p class="text-xs text-gray-500 mt-1">Caja #{{ $caja->id }} · abierta {{ $caja->abierta_en->format('d/m/Y H:i') }}</p>
          @endif
          @if ($faltaNit)
            <p class="text-xs text-amber-700 mt-1">Falta el NIT del emisor en Configuración: sin él no se pueden abrir el PDF ni el XML de las facturas.</p>
          @endif
        </div>
        <button id="btnNuevo" class="px-4 py-2 rounded-lg bg-brand text-white text-sm font-semibold hover:bg-brand-dark">+ Nueva venta</button>
      </div>

      @if (session('estado'))
        <div class="mb-4 rounded-lg bg-brand-soft text-brand p-3 text-sm font-semibold">{{ session('estado') }}</div>
      @endif
      @unless ($caja)
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-lg bg-amber-50 text-amber-800 p-3 text-sm">
          <p class="font-semibold">No tiene una caja abierta: abra la caja para poder cobrar.</p>
          <a href="{{ route('caja.index') }}" class="px-4 py-2 rounded-lg bg-brand text-white text-sm font-semibold hover:bg-brand-dark">Abrir caja</a>
        </div>
      @endunless

      <div class="bg-white rounded-2xl border border-gray-200 p-4 flex-1 flex flex-col min-h-0">
        <div class="flex flex-wrap gap-3 mb-4">
          <input id="buscar" class="flex-1 min-w-[200px] px-3 py-2 rounded-lg border border-gray-200 text-sm focus:outline-none focus:ring-2 focus:ring-brand/30" placeholder="Buscar producto o código…">
        </div>
        <div id="categorias" class="flex flex-wrap gap-2 mb-4"></div>
        <div id="productos" class="flex-1 min-h-0 grid grid-cols-2 sm:grid-cols-3 xl:grid-cols-4 auto-rows-max content-start gap-4 overflow-y-auto scroll-thin pr-1 pb-1"></div>
      </div>
    </section>

    <!-- ---------- Pedido ---------- -->
    <section class="w-[360px] shrink-0 bg-white rounded-2xl border border-gray-200 flex flex-col">
      <div class="p-4 border-b border-gray-100 space-y-3">
        <label for="cliente" class="block text-xs font-semibold text-gray-500">Cliente</label>
        <select id="cliente" class="w-full px-3 py-2 rounded-lg border border-gray-200 text-sm"></select>
        <h2 class="font-bold text-lg">Pedido <span id="numPedido" class="text-brand"></span></h2>
      </div>
      <div id="carrito" class="flex-1 overflow-y-auto scroll-thin p-4 space-y-3"></div>
      <div class="p-4 border-t border-gray-100 space-y-2 text-sm">
        <div class="flex justify-between"><span class="text-gray-500">Subtotal</span><span id="subtotal">$ 0</span></div>
        <div class="flex justify-between"><span class="text-gray-500">IVA {{ $datos['iva'] }} %</span><span id="iva">$ 0</span></div>
        <div class="flex justify-between text-lg font-extrabold pt-2 border-t border-gray-100"><span>Total</span><span id="total">$ 0</span></div>
        <div class="grid grid-cols-2 gap-2 pt-2">
          <button id="btnVaciar" class="py-2.5 rounded-lg border border-gray-200 font-semibold text-gray-600 hover:bg-gray-50">Vaciar</button>
          <button id="btnCobrar" class="py-2.5 rounded-lg bg-brand text-white font-semibold hover:bg-brand-dark disabled:opacity-40" disabled>Cobrar</button>
        </div>
      </div>
    </section>
  </main>
@endsection

@push('modales')
<!-- ============ MODAL: COBRO ============ -->
<div id="modalCobro" class="fixed inset-0 bg-black/40 hidden items-center justify-center p-4 z-40">
  <div class="bg-white rounded-2xl w-full max-w-md p-6 shadow-xl">
    <div class="flex items-start justify-between mb-4">
      <h3 class="text-lg font-bold">Cobrar</h3>
      <div class="text-right"><p class="text-xs text-gray-500">Total a pagar</p><p id="cobroTotal" class="text-xl font-extrabold text-brand">$ 0</p></div>
    </div>
    <div id="mediosPago" class="grid grid-cols-4 gap-2 mb-4"></div>
    <input id="montoRecibido" class="w-full text-center text-2xl font-bold py-3 rounded-lg border border-gray-200 mb-3" readonly>
    <div class="text-sm space-y-1 mb-3">
      <div class="flex justify-between"><span class="text-gray-500">Recibido</span><span id="cobroRecibido">$ 0</span></div>
      <div class="flex justify-between font-semibold"><span id="lblCambio" class="text-gray-500">Cambio</span><span id="cobroCambio">$ 0</span></div>
    </div>
    <div id="montosRapidos" class="grid grid-cols-4 gap-2 mb-2"></div>
    <div id="teclado" class="grid grid-cols-3 gap-2 mb-4"></div>
    <div class="grid grid-cols-2 gap-2">
      <button id="btnCancelarCobro" class="py-3 rounded-lg border border-gray-200 font-semibold">Cancelar</button>
      <button id="btnFacturar" class="py-3 rounded-lg bg-brand text-white font-semibold hover:bg-brand-dark disabled:opacity-40">Completar pago y facturar</button>
    </div>
  </div>
</div>

<!-- ============ MODAL: RESULTADO ============ -->
<div id="modalResultado" class="fixed inset-0 bg-black/40 hidden items-center justify-center p-4 z-50">
  <div class="bg-white rounded-2xl w-full max-w-2xl p-6 shadow-xl max-h-[90vh] overflow-y-auto scroll-thin">
    <div class="flex items-center justify-between mb-4">
      <h3 id="resTitulo" class="text-lg font-bold">Enviando a la DIAN…</h3>
      <button id="btnCerrarRes" class="text-gray-400 hover:text-gray-700 text-xl">×</button>
    </div>
    <div id="resResumen" class="space-y-3 text-sm"></div>
    <div class="grid md:grid-cols-2 gap-3 mt-4">
      <details class="bg-gray-50 rounded-lg p-3 text-xs"><summary class="font-semibold cursor-pointer">JSON enviado</summary><pre id="resRequest" class="mt-2 whitespace-pre-wrap break-all"></pre></details>
      <details class="bg-gray-50 rounded-lg p-3 text-xs"><summary class="font-semibold cursor-pointer">Respuesta del API</summary><pre id="resResponse" class="mt-2 whitespace-pre-wrap break-all"></pre></details>
    </div>
  </div>
</div>
@endpush

@push('scripts')
  <!-- Librería para dibujar el código QR de la factura -->
  <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
  <script>window.datosPos = @json($datos);</script>
  @vite('resources/js/pos.js')
@endpush
