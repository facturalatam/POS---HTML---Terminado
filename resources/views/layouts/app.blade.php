@php
  $usuario = auth()->user();
  $enlace = 'flex items-center gap-3 px-3 py-2 rounded-lg text-gray-600 hover:bg-gray-50';
  $enlaceActivo = 'flex items-center gap-3 px-3 py-2 rounded-lg bg-brand-soft text-brand font-semibold';
@endphp
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <title>@yield('titulo', 'Punto de venta') · {{ config('app.name') }}</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-gray-100 font-sans text-ink print:bg-white">
<div class="flex h-screen overflow-hidden print:block print:h-auto print:overflow-visible">

  <!-- ============ MENÚ LATERAL ============ -->
  <aside class="hidden md:flex w-60 flex-col bg-white border-r border-gray-200 print:hidden">
    <div class="flex items-center gap-2 px-5 h-16 border-b border-gray-100">
      <div class="w-8 h-8 rounded-lg bg-brand text-white grid place-items-center font-bold">F</div>
      <span class="font-extrabold text-base whitespace-nowrap">Facturalatam <span class="text-brand">POS</span></span>
    </div>
    <div class="flex items-center gap-3 px-5 py-4">
      <div class="w-10 h-10 rounded-full bg-brand-soft text-brand grid place-items-center font-bold">{{ $usuario->iniciales() }}</div>
      <div class="min-w-0">
        <p class="font-semibold text-sm truncate">{{ $usuario->nombre }}</p>
        <p class="text-xs text-gray-500">{{ $usuario->nombreRol() }}</p>
      </div>
    </div>
    <nav class="px-3 space-y-1 text-sm">
      <a class="{{ request()->routeIs('pos') ? $enlaceActivo : $enlace }}" href="{{ route('pos') }}">Punto de venta</a>
      <a class="{{ request()->routeIs('ventas.*') ? $enlaceActivo : $enlace }}" href="{{ route('ventas.index') }}">Ventas</a>
      <a class="{{ request()->routeIs('caja.*') ? $enlaceActivo : $enlace }}" href="{{ route('caja.index') }}">Caja</a>
      @if ($usuario->esAdmin())
        <p class="px-3 pt-4 pb-1 text-xs uppercase tracking-wide text-gray-400">Sistema</p>
        <a class="{{ request()->routeIs('reportes.*') ? $enlaceActivo : $enlace }}" href="{{ route('reportes.index') }}">Reportes</a>
        <a class="{{ request()->routeIs('facturas-proveedores.*') ? $enlaceActivo : $enlace }}" href="{{ route('facturas-proveedores.index') }}">Facturas de proveedores</a>
        <a class="{{ request()->routeIs('configuracion.*') ? $enlaceActivo : $enlace }}" href="{{ route('configuracion.edit') }}">Configuración</a>
      @endif
    </nav>
    <form method="POST" action="{{ route('logout') }}" class="mt-auto px-3 pb-2">
      @csrf
      <button type="submit" class="w-full flex items-center gap-3 px-3 py-2 rounded-lg text-sm text-gray-600 hover:bg-gray-50">Salir</button>
    </form>
    <div class="p-4 text-xs text-gray-400">Taller API DIAN 2027</div>
  </aside>

  <!-- ============ CONTENIDO ============ -->
  <div class="flex-1 flex flex-col min-w-0">
    <header class="h-16 bg-white border-b border-gray-200 flex items-center justify-between gap-4 px-6 print:hidden">
      <div class="min-w-0 flex-1">@yield('cabecera')</div>
      <div class="flex items-center gap-3">
        @if ($enHabilitacion)
          <span class="text-xs font-semibold px-3 py-1 rounded-full bg-amber-100 text-amber-700">Habilitación</span>
        @else
          <span class="text-xs font-semibold px-3 py-1 rounded-full bg-brand-soft text-brand">Envío directo</span>
        @endif
        <nav class="md:hidden flex items-center gap-3 text-sm font-semibold text-brand">
          <a href="{{ route('pos') }}">POS</a>
          <a href="{{ route('ventas.index') }}">Ventas</a>
          <a href="{{ route('caja.index') }}">Caja</a>
          @if ($usuario->esAdmin())
            <a href="{{ route('reportes.index') }}">Reportes</a>
            <a href="{{ route('facturas-proveedores.index') }}">Proveedores</a>
            <a href="{{ route('configuracion.edit') }}">Config.</a>
          @endif
          <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit">Salir</button>
          </form>
        </nav>
      </div>
    </header>

    @yield('contenido')
  </div>
</div>

@stack('modales')

<div id="toast" class="fixed bottom-4 left-1/2 -translate-x-1/2 bg-slate2 text-white text-sm px-4 py-2 rounded-lg hidden z-50 print:hidden"></div>

@stack('scripts')
</body>
</html>
