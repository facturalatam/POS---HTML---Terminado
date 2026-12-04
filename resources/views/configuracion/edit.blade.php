@extends('layouts.app')

@section('titulo', 'Configuración')

@section('contenido')
  <main class="flex-1 overflow-y-auto scroll-thin p-6">
    <div class="mb-4">
      <h1 class="text-2xl font-extrabold">Configuración</h1>
      <p class="text-sm text-gray-500">Inicio · Configuración</p>
    </div>

    <div class="space-y-6">
      <form method="POST" action="{{ route('configuracion.update') }}" class="bg-white rounded-2xl border border-gray-200 w-full max-w-lg p-6 space-y-3 text-sm">
        @csrf
        @method('PUT')
        <h2 class="text-lg font-bold">Facturación electrónica</h2>

        @if (session('estado'))
          <div class="rounded-lg bg-brand-soft text-brand p-3 font-semibold">{{ session('estado') }}</div>
        @endif
        @if ($errors->any())
          <div class="rounded-lg bg-red-50 text-red-700 p-3">
            @foreach ($errors->all() as $error)
              <p>{{ $error }}</p>
            @endforeach
          </div>
        @endif

        <div class="text-xs bg-amber-50 text-amber-800 rounded-lg p-3 space-y-1">
          <p>La URL y el token del API van en el archivo <code>.env</code> del servidor (<code>APIDIAN_URL</code> y <code>APIDIAN_TOKEN</code>). No se guardan en la base de datos ni llegan al navegador.</p>
          <p>
            @if ($apiConfigurado)
              API configurado: <b>{{ $apiUrl }}</b>
            @else
              <b>Falta configurar APIDIAN_URL y APIDIAN_TOKEN en el .env.</b>
            @endif
          </p>
          @if (blank($configuracion->nit_emisor))
            <p><b>Falta el NIT del emisor:</b> sin él no se pueden abrir el PDF ni el XML de las facturas.</p>
          @endif
        </div>

        <div class="grid grid-cols-2 gap-3">
          <label class="block">NIT del emisor <input name="nit_emisor" value="{{ old('nit_emisor', $configuracion->nit_emisor) }}" class="mt-1 w-full px-3 py-2 rounded-lg border border-gray-200" placeholder="sin dígito de verificación"></label>
          <label class="block">TestSetId (habilitación) <input name="test_set_id" value="{{ old('test_set_id', $configuracion->test_set_id) }}" class="mt-1 w-full px-3 py-2 rounded-lg border border-gray-200" placeholder="vacío = envío directo"></label>
          <label class="block">Prefijo <input name="prefijo" value="{{ old('prefijo', $configuracion->prefijo) }}" required class="mt-1 w-full px-3 py-2 rounded-lg border border-gray-200"></label>
          <label class="block">N.º de resolución <input name="resolucion" value="{{ old('resolucion', $configuracion->resolucion) }}" required class="mt-1 w-full px-3 py-2 rounded-lg border border-gray-200"></label>
          <label class="block">Siguiente número <input name="siguiente_numero" type="number" min="1" value="{{ old('siguiente_numero', $configuracion->siguiente_numero) }}" required class="mt-1 w-full px-3 py-2 rounded-lg border border-gray-200"></label>
          <label class="block">Enviar correo al cliente
            @php $enviarCorreo = (string) old('enviar_correo', $configuracion->enviar_correo ? '1' : '0'); @endphp
            <select name="enviar_correo" class="mt-1 w-full px-3 py-2 rounded-lg border border-gray-200">
              <option value="0" @selected($enviarCorreo === '0')>No</option>
              <option value="1" @selected($enviarCorreo === '1')>Sí</option>
            </select>
          </label>
        </div>

        <p class="text-xs text-gray-500">El siguiente número debe ser mayor que el último usado con el mismo prefijo.</p>

        <div class="flex justify-end gap-2 pt-2">
          <a href="{{ route('pos') }}" class="px-4 py-2 rounded-lg border border-gray-200 font-semibold">Cerrar</a>
          <button type="submit" data-enviando="Guardando…" class="px-4 py-2 rounded-lg bg-brand text-white font-semibold disabled:opacity-40">Guardar</button>
        </div>
      </form>

      <form method="POST" action="{{ route('configuracion.enlace-dian') }}" class="bg-white rounded-2xl border border-gray-200 w-full max-w-lg p-6 space-y-3 text-sm">
        @csrf
        @method('PUT')
        <h2 class="text-lg font-bold">Facturas de proveedores</h2>

        @if (session('estado_enlace'))
          <div class="rounded-lg bg-brand-soft text-brand p-3 font-semibold">{{ session('estado_enlace') }}</div>
        @endif
        @if ($errors->enlaceDian->any())
          <div class="rounded-lg bg-red-50 text-red-700 p-3">
            @foreach ($errors->enlaceDian->all() as $error)
              <p>{{ $error }}</p>
            @endforeach
          </div>
        @endif

        <div class="text-xs bg-amber-50 text-amber-800 rounded-lg p-3 space-y-1">
          <p>Pegue el enlace con token que la DIAN envía al correo de la empresa. Vence: cuando la consulta diga que venció, pida uno nuevo y péguelo aquí.</p>
          <p>
            @if ($consultasConfiguradas)
              Clave de consultas configurada (<code>APIDIAN_API_KEY</code>).
            @else
              <b>Falta configurar APIDIAN_API_KEY en el .env.</b>
            @endif
          </p>
        </div>

        <label class="block">Enlace de la DIAN <textarea name="enlace_dian" rows="3" class="mt-1 w-full px-3 py-2 rounded-lg border border-gray-200 break-all" placeholder="vacío = sin consulta de proveedores">{{ old('enlace_dian', $configuracion->enlace_dian) }}</textarea></label>

        <div class="flex justify-end gap-2 pt-2">
          <button type="submit" data-enviando="Guardando…" class="px-4 py-2 rounded-lg bg-brand text-white font-semibold disabled:opacity-40">Guardar</button>
        </div>
      </form>
    </div>
  </main>
@endsection
